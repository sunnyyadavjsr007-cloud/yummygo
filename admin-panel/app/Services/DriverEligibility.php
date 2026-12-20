<?php

namespace App\Services;

use App\Models\DriverVehicle;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * The one place that decides what a driver may do, from their approved vehicle and its class:
 * food and grocery delivery, which ride tiers, which parcel types (and the weight range of each).
 *
 * Delivery, ride dispatch, ride accept, the parcel list and going online all ask here, so no route can bypass a rule.
 * Every check returns null when the driver may, or a short code that {@see message()} turns into words for the app.
 */
class DriverEligibility
{
    public function __construct(private readonly DriverVehicles $vehicles = new DriverVehicles())
    {
    }

    /** The driver's vehicle when it can work today: approved, and none of its required documents expired. */
    public function workingVehicle(User $driver): ?DriverVehicle
    {
        $v = $this->vehicles->current($driver);

        return ($v && $v->status === 'approved' && $this->expiredDocuments($v) === []) ? $v : null;
    }

    /** Names of required documents that are past their expiry date. */
    public function expiredDocuments(DriverVehicle $v): array
    {
        $required = array_map('intval', $v->vehicleClass->document_type_ids ?? []);

        return $v->documents()->whereIn('driver_document_type_id', $required)->whereNotNull('expiry_date')->whereDate('expiry_date', '<', now()->toDateString())->with('type')->get()
            ->map(fn ($d) => $d->type?->name)->filter()->values()->all();
    }

    private function missing(User $driver): string
    {
        $v = $this->vehicles->current($driver);
        if (! $v) {
            return $this->vehicles->submission($driver) ? 'vehicle_waiting' : 'vehicle_missing';
        }

        return $v->status === 'suspended' || $this->expiredDocuments($v) ? 'vehicle_suspended' : 'vehicle_missing';
    }

    public function deliveryFailure(User $driver): ?string
    {
        $v = $this->workingVehicle($driver);
        if (! $v) {
            return $this->missing($driver);
        }

        return $v->vehicleClass->allows_delivery ? null : 'delivery_not_allowed';
    }

    /** $tierId null (a booking with no tier) is open to any driver whose vehicle can take rides. */
    public function rideFailure(User $driver, ?int $tierId): ?string
    {
        $v = $this->workingVehicle($driver);
        if (! $v) {
            return $this->missing($driver);
        }
        $tiers = array_map('intval', $v->vehicleClass->ride_vehicle_type_ids ?? []);
        if ($tiers === []) {
            return 'rides_not_allowed';
        }

        return ($tierId === null || $tierId === 0 || in_array($tierId, $tiers, true)) ? null : 'ride_tier_not_allowed';
    }

    /** @return list<int> */
    public function allowedRideTierIds(User $driver): array
    {
        $v = $this->workingVehicle($driver);

        return $v ? array_map('intval', $v->vehicleClass->ride_vehicle_type_ids ?? []) : [];
    }

    /** @return list<int> */
    public function allowedParcelTypeIds(User $driver): array
    {
        $v = $this->workingVehicle($driver);

        return $v ? array_map('intval', $v->vehicleClass->parcel_vehicle_type_ids ?? []) : [];
    }

    /** The parcel's type must be one the vehicle carries, and its weight inside that type's range. */
    public function parcelFailure(User $driver, ?int $typeId, float $weightKg): ?string
    {
        $v = $this->workingVehicle($driver);
        if (! $v) {
            return $this->missing($driver);
        }
        $allowed = array_map('intval', $v->vehicleClass->parcel_vehicle_type_ids ?? []);
        if ($allowed === []) {
            return 'parcels_not_allowed';
        }
        if (! $typeId || ! in_array($typeId, $allowed, true)) {
            return 'parcel_type_not_allowed';
        }
        $type = \App\Models\ParcelVehicleType::find($typeId);
        if ($type && $weightKg > 0 && (float) $type->max_weight_kg > 0 && $weightKg > (float) $type->max_weight_kg) {
            return 'parcel_overweight';
        }

        return null;
    }

    /** May the driver go online for this product ("delivery" or "ride_parcel")? */
    public function productFailure(User $driver, string $product): ?string
    {
        if ($product === 'delivery') {
            return $this->deliveryFailure($driver);
        }
        $v = $this->workingVehicle($driver);
        if (! $v) {
            return $this->missing($driver);
        }
        $c = $v->vehicleClass;

        return (($c->ride_vehicle_type_ids ?? []) === [] && ($c->parcel_vehicle_type_ids ?? []) === []) ? 'rides_not_allowed' : null;
    }

    public function message(?string $code, ?User $driver = null): ?string
    {
        $class = $driver ? ($this->vehicles->current($driver)?->vehicleClass?->name ?? null) : null;
        $on = $class ? "A {$class} " : 'Your vehicle ';

        return match ($code) {
            null => null,
            'vehicle_missing' => 'Register your vehicle first. Add it under My vehicle in your profile.',
            'vehicle_waiting' => 'Your vehicle is waiting for approval. You can work once it is approved.',
            'vehicle_suspended' => 'Your vehicle is suspended because a document expired. Upload the renewed document under My vehicle.',
            'delivery_not_allowed' => $on . 'cannot be used for food and grocery delivery.',
            'rides_not_allowed' => $on . 'cannot take rides or parcels.',
            'ride_tier_not_allowed' => $on . 'cannot take this type of ride.',
            'parcels_not_allowed' => $on . 'cannot carry parcels.',
            'parcel_type_not_allowed' => $on . 'cannot carry this parcel.',
            'parcel_overweight' => 'This parcel is heavier than your vehicle can carry.',
            default => 'Your vehicle cannot take this job.',
        };
    }

    /** Takes the driver offline at once, for example when their vehicle is suspended. */
    public function forceOffline(int $driverId): void
    {
        $status = Cache::get("driver_status_{$driverId}", []);
        if (! empty($status['is_online'])) {
            $status['is_online'] = false;
            Cache::put("driver_status_{$driverId}", $status, now()->addDays(7));
        }
    }
}
