<?php

namespace App\Services;

use App\Models\DriverServiceMode;
use App\Models\DriverServiceRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Which services a driver is enabled for, and how they ask for more.
 *
 * Two services: "delivery" (food and grocery orders) and "ride_parcel" (rides, hourly rentals and parcels). This reads and
 * writes the settings the platform already had (driver service modes and the ride switch), so nothing changes for drivers
 * already working: a driver with no modes set has always been a food and grocery driver.
 */
class DriverAccess
{
    public const PRODUCTS = ['delivery' => 'Delivery', 'ride_parcel' => 'Ride and Parcel'];

    // ───────────── reading ─────────────

    public function productForMode(?string $mode): string
    {
        return in_array($mode, ['parcel', 'ride', 'rental', 'rides', 'rentals', 'parcels'], true) ? 'ride_parcel' : 'delivery';
    }

    public function enabled(User $driver, string $product): bool
    {
        $modes = $driver->driverServiceModes()->get();
        if ($product === 'ride_parcel') {
            return (bool) $driver->ride_service_enabled || $modes->where('is_active', true)->where('service_type', 'parcel')->isNotEmpty();
        }
        $active = $modes->where('is_active', true)->pluck('service_type');

        return $modes->isEmpty() || $active->isEmpty() || $active->intersect(['food', 'grocery'])->isNotEmpty();
    }

    /**
     * @return array{product:string,label:string,enabled:bool,entitled:bool,status:string,state:string,note:?string,requested_at:?string}
     *         status: enabled | requested | rejected | none
     */
    public function state(User $driver, string $product): array
    {
        $enabled = $this->enabled($driver, $product);
        $last = DriverServiceRequest::where('driver_id', $driver->id)->where('product', $product)->latest('id')->first();
        $status = $enabled ? 'enabled' : match ($last?->status) {
            'requested' => 'requested', 'rejected' => 'rejected', default => 'none',
        };
        // the vehicle is checked on top of the admin's switch: switched on, but the vehicle may not allow it
        $blockCode = $enabled ? (new DriverEligibility())->productFailure($driver, $product) : null;

        return [
            'product' => $product, 'label' => self::PRODUCTS[$product], 'enabled' => $enabled,
            // older app builds read these two
            'entitled' => $enabled, 'state' => $enabled ? 'active' : 'none',
            'status' => $status, 'note' => $status === 'rejected' ? $last?->decision_note : null,
            'vehicle_blocked' => $blockCode !== null, 'vehicle_block_code' => $blockCode,
            'vehicle_block_message' => $blockCode !== null ? (new DriverEligibility())->message($blockCode, $driver) : null,
            'requested_at' => $status === 'requested' ? $last?->created_at?->toIso8601String() : null,
        ];
    }

    public function can(User $driver, string $product): bool
    {
        return $this->enabled($driver, $product);
    }

    /** Why the driver's vehicle does not allow this service, or null when it does. */
    public function vehicleRefusal(User $driver, string $product): ?string
    {
        return (new DriverEligibility())->productFailure($driver, $product);
    }

    public function summary(User $driver): array
    {
        $products = [];
        foreach (array_keys(self::PRODUCTS) as $p) {
            $products[$p] = $this->state($driver, $p);
        }

        return [
            'enforced' => false, // kept so older app builds read it
            'products' => $products,
            'open' => array_keys(array_filter($products, fn ($s) => $s['enabled'])),
            'any' => collect($products)->contains(fn ($s) => $s['enabled']),
        ];
    }

    // ───────────── asking and deciding ─────────────

    public function request(User $driver, string $product, array $data = []): DriverServiceRequest
    {
        $this->assertProduct($product);
        if ($this->enabled($driver, $product)) {
            throw new DriverAccessException('You can already work in ' . self::PRODUCTS[$product] . '.', 'ALREADY_ENABLED', 409);
        }
        if (DriverServiceRequest::where('driver_id', $driver->id)->where('product', $product)->where('status', 'requested')->exists()) {
            throw new DriverAccessException('Your request is already with our team. We will let you know.', 'ALREADY_REQUESTED', 409);
        }

        $answers = is_array($data['answers'] ?? null) ? $data['answers'] : [];

        return DriverServiceRequest::create([
            'driver_id' => $driver->id, 'product' => $product, 'status' => 'requested',
            'message' => $this->clip($answers['message'] ?? $data['message'] ?? null, 500),
            'vehicle_type' => $this->clip($answers['vehicle_type'] ?? $data['vehicle_type'] ?? null, 80),
            'vehicle_number' => $this->clip($answers['vehicle_number'] ?? $data['vehicle_number'] ?? null, 40),
            'answers' => $answers ?: null, 'documents' => ($data['documents'] ?? []) ?: null,
        ]);
    }

    /**
     * Approves a request and switches the service on. For ride_parcel the ride switch goes on, and parcel mode too when
     * parcel vehicle types are given (parcel mode needs at least one).
     * @param list<int> $parcelVehicleTypeIds
     */
    public function approve(DriverServiceRequest $req, User $admin, ?string $note = null, array $parcelVehicleTypeIds = []): DriverServiceRequest
    {
        $this->assertOpen($req);

        return DB::transaction(function () use ($req, $admin, $note, $parcelVehicleTypeIds) {
            $driver = $req->driver;
            if ($req->product === 'delivery') {
                foreach (['food', 'grocery'] as $mode) {
                    DriverServiceMode::updateOrCreate(['driver_id' => $driver->id, 'service_type' => $mode], ['is_active' => true]);
                }
            } else {
                $driver->forceFill(['ride_service_enabled' => true])->save();
                $ids = array_values(array_unique(array_filter(array_map('intval', $parcelVehicleTypeIds))));
                if ($ids) {
                    DriverServiceMode::updateOrCreate(['driver_id' => $driver->id, 'service_type' => 'parcel'], ['is_active' => true]);
                    $driver->parcelVehicleTypes()->syncWithPivotValues($ids, ['is_active' => true]);
                }
                if ($req->vehicle_type && ! $driver->vehicle_type) {
                    $driver->forceFill(['vehicle_type' => $req->vehicle_type, 'vehicle_number' => $req->vehicle_number ?: $driver->vehicle_number])->save();
                }
            }
            $licence = $req->answers['licence_number'] ?? null;
            if ($licence && ! $driver->license_number) {
                $driver->forceFill(['license_number' => mb_substr((string) $licence, 0, 60)])->save();
            }
            $req->update(['status' => 'approved', 'decision_note' => $this->clip($note, 255), 'decided_by' => $admin->id, 'decided_at' => now()]);
            (new DriverVehicles())->ensureFromRequest($driver, $req);

            return $req;
        });
    }

    public function reject(DriverServiceRequest $req, User $admin, string $reason): DriverServiceRequest
    {
        $this->assertOpen($req);
        $req->update(['status' => 'rejected', 'decision_note' => $this->clip($reason, 255), 'decided_by' => $admin->id, 'decided_at' => now()]);

        return $req;
    }

    // ───────────── helpers ─────────────

    private function assertProduct(string $product): void
    {
        if (! isset(self::PRODUCTS[$product])) {
            throw new DriverAccessException('Unknown service.', 'INVALID_PRODUCT', 422);
        }
    }

    private function assertOpen(DriverServiceRequest $req): void
    {
        if ($req->status !== 'requested') {
            throw new DriverAccessException('This request was already decided.', 'INVALID_STATE', 409);
        }
    }

    private function clip(?string $v, int $max): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, $max);
    }
}
