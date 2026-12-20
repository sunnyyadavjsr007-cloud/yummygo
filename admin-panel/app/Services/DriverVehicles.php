<?php

namespace App\Services;

use App\Models\DriverDocumentType;
use App\Models\DriverServiceRequest;
use App\Models\DriverVehicle;
use App\Models\DriverVehicleClass;
use App\Models\DriverVehicleDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A driver has one vehicle, of a class that decides what they may do. This registers it, reviews its documents, switches it
 * on or off, and carries today's drivers over without cutting anyone off.
 */
class DriverVehicles
{
    // ───────────── reading ─────────────

    /** The vehicle the driver works with now (approved, or suspended until a document is renewed). */
    public function current(User|int $driver): ?DriverVehicle
    {
        $id = $driver instanceof User ? $driver->id : $driver;

        return DriverVehicle::with('vehicleClass')->where('driver_id', $id)->whereIn('status', ['approved', 'suspended'])->latest('id')->first();
    }

    /** A new vehicle waiting for review (or sent back), newer than the current one. */
    public function submission(User|int $driver): ?DriverVehicle
    {
        $id = $driver instanceof User ? $driver->id : $driver;

        return DriverVehicle::with('vehicleClass')->where('driver_id', $id)->whereIn('status', ['pending', 'rejected'])->latest('id')->first();
    }

    /** What this vehicle lets the driver do, in plain words. */
    public function describe(DriverVehicle $v): array
    {
        $c = $v->vehicleClass;
        $kg = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.') ?: '0';

        return [
            'delivery' => (bool) $c->allows_delivery,
            'ride_tiers' => $c->rideTypes()->pluck('name')->all(),
            'parcels' => $c->parcelTypes()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'min_kg' => (float) $p->min_weight_kg, 'max_kg' => (float) $p->max_weight_kg, 'range' => $kg($p->min_weight_kg) . ' to ' . $kg($p->max_weight_kg) . ' kg'])->values()->all(),
        ];
    }

    /** Names of the required documents of the vehicle's class that are not approved yet. */
    public function missingForApproval(DriverVehicle $v): array
    {
        $approved = $v->documents()->where('status', 'approved')->pluck('driver_document_type_id')->all();

        return $v->vehicleClass->documentTypes()->reject(fn ($d) => in_array($d->id, $approved, true))->pluck('name')->all();
    }

    // ───────────── registering ─────────────

    /**
     * @param array{vehicle_number:?string,make:?string,model:?string,year:?int} $details
     * @param array<int, array{file:string,number:?string,expiry:?string}> $docs keyed by document type id
     */
    public function register(User $driver, DriverVehicleClass $class, array $details, array $docs): DriverVehicle
    {
        return DB::transaction(function () use ($driver, $class, $details, $docs) {
            // a new submission replaces an earlier one that was never approved
            DriverVehicle::where('driver_id', $driver->id)->whereIn('status', ['pending', 'rejected'])->each(function (DriverVehicle $old) {
                $old->documents()->get()->each(fn ($d) => $d->file && ! str_starts_with($d->file, 'legacy:') ? \App\Services\MediaStorage::delete($d->file) : null);
                $old->delete();
            });

            $vehicle = DriverVehicle::create($details + ['driver_id' => $driver->id, 'driver_vehicle_class_id' => $class->id, 'status' => 'pending']);
            foreach ($docs as $typeId => $d) {
                DriverVehicleDocument::create(['driver_vehicle_id' => $vehicle->id, 'driver_document_type_id' => $typeId, 'file' => $d['file'], 'number' => $d['number'] ?? null, 'expiry_date' => $d['expiry'] ?? null, 'status' => 'pending']);
            }

            return $vehicle;
        });
    }

    /** One document uploaded again (a rejected one, or a renewal). It goes back to admin. */
    public function replaceDocument(DriverVehicle $v, DriverDocumentType $type, string $file, ?string $number, ?string $expiry): DriverVehicleDocument
    {
        $doc = DriverVehicleDocument::firstOrNew(['driver_vehicle_id' => $v->id, 'driver_document_type_id' => $type->id]);
        if ($doc->file && ! str_starts_with((string) $doc->file, 'legacy:')) {
            \App\Services\MediaStorage::delete($doc->file);
        }
        $doc->fill(['file' => $file, 'number' => $number ?? $doc->number, 'expiry_date' => $expiry, 'status' => 'pending', 'reject_reason' => null, 'reviewed_by' => null, 'reviewed_at' => null])->save();

        return $doc;
    }

    // ───────────── review ─────────────

    public function approveDocument(DriverVehicleDocument $doc, User $admin): DriverVehicleDocument
    {
        $doc->update(['status' => 'approved', 'reject_reason' => null, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);

        return $doc;
    }

    public function rejectDocument(DriverVehicleDocument $doc, User $admin, string $reason): DriverVehicleDocument
    {
        $doc->update(['status' => 'rejected', 'reject_reason' => mb_substr($reason, 0, 255), 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);

        return $doc;
    }

    public function approveVehicle(DriverVehicle $v, User $admin): DriverVehicle
    {
        if (! in_array($v->status, ['pending', 'rejected'], true)) {
            throw ValidationException::withMessages(['vehicle' => 'Only a waiting vehicle can be approved.']);
        }
        $missing = $this->missingForApproval($v);
        if ($missing) {
            throw ValidationException::withMessages(['vehicle' => 'Approve these documents first: ' . implode(', ', $missing) . '.']);
        }

        return DB::transaction(function () use ($v, $admin) {
            DriverVehicle::where('driver_id', $v->driver_id)->whereIn('status', ['approved', 'suspended'])->where('id', '!=', $v->id)->update(['status' => 'replaced']);
            $v->update(['status' => 'approved', 'status_reason' => null, 'needs_review' => false, 'review_note' => null, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            $this->syncDriverFlags($v->fresh('vehicleClass'));

            return $v->fresh();
        });
    }

    public function rejectVehicle(DriverVehicle $v, User $admin, string $reason): DriverVehicle
    {
        if ($v->status !== 'pending') {
            throw ValidationException::withMessages(['vehicle' => 'Only a waiting vehicle can be rejected.']);
        }
        $v->update(['status' => 'rejected', 'status_reason' => mb_substr($reason, 0, 255), 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);

        return $v;
    }

    public function suspend(DriverVehicle $v, string $reason, ?User $admin = null): DriverVehicle
    {
        if ($v->status !== 'approved') {
            throw ValidationException::withMessages(['vehicle' => 'Only an approved vehicle can be suspended.']);
        }
        $v->update(['status' => 'suspended', 'status_reason' => mb_substr($reason, 0, 255), 'reviewed_by' => $admin?->id, 'reviewed_at' => now()]);
        (new DriverEligibility($this))->forceOffline($v->driver_id);

        return $v;
    }

    public function reinstate(DriverVehicle $v, User $admin): DriverVehicle
    {
        if ($v->status !== 'suspended') {
            throw ValidationException::withMessages(['vehicle' => 'Only a suspended vehicle can be reinstated.']);
        }
        $expired = $v->documents()->whereNotNull('expiry_date')->whereDate('expiry_date', '<', now()->toDateString())->with('type')->get();
        if ($expired->isNotEmpty()) {
            throw ValidationException::withMessages(['vehicle' => 'Expired: ' . $expired->map(fn ($d) => $d->type?->name)->filter()->implode(', ') . '. A renewed copy must be uploaded and approved first.']);
        }
        $v->update(['status' => 'approved', 'status_reason' => null, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);

        return $v;
    }

    public function markReviewed(DriverVehicle $v, User $admin): DriverVehicle
    {
        $v->update(['needs_review' => false, 'review_note' => null, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);

        return $v;
    }

    /** Keeps the older driver settings the rest of the app still reads in line with the approved vehicle. */
    private function syncDriverFlags(DriverVehicle $v): void
    {
        $driver = User::find($v->driver_id);
        if ($driver) {
            $driver->forceFill(['vehicle_type' => $v->vehicleClass->name, 'vehicle_number' => $v->vehicle_number ?: $driver->vehicle_number])->save();
        }
    }

    // ───────────── vehicles that arrive with an approval ─────────────

    /** Classes a driver can pick when applying for a service ("delivery" or "ride_parcel"). */
    public function classesForProduct(string $product)
    {
        return DriverVehicleClass::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()->filter(function (DriverVehicleClass $c) use ($product) {
            return $product === 'delivery'
                ? (bool) $c->allows_delivery
                : (! empty($c->ride_vehicle_type_ids) || ! empty($c->parcel_vehicle_type_ids));
        })->values();
    }

    /**
     * An application the admin approved: the driver gets the service they applied for and an approved vehicle whose
     * documents are the ones they uploaded with the application (the admin has looked at them while approving it).
     * @param array{product:string,class_id:int,vehicle_number:?string,make:?string,model:?string,year:?int,documents:array<int,array{file:string,number:?string,expiry:?string}>} $service
     */
    public function createFromApplication(User $driver, array $service): ?DriverVehicle
    {
        $class = DriverVehicleClass::find($service['class_id'] ?? 0);
        if (! $class) {
            return null;
        }

        $vehicle = DB::transaction(function () use ($driver, $class, $service) {
            $v = DriverVehicle::create([
                'driver_id' => $driver->id, 'driver_vehicle_class_id' => $class->id, 'vehicle_number' => $service['vehicle_number'] ?? null,
                'make' => $service['make'] ?? null, 'model' => $service['model'] ?? null, 'year' => $service['year'] ?? null,
                'status' => 'approved', 'reviewed_at' => now(),
            ]);
            foreach (($service['documents'] ?? []) as $typeId => $d) {
                DriverVehicleDocument::create(['driver_vehicle_id' => $v->id, 'driver_document_type_id' => (int) $typeId, 'file' => $d['file'] ?? null, 'number' => $d['number'] ?? null, 'expiry_date' => $d['expiry'] ?? null, 'status' => 'approved', 'reviewed_at' => now()]);
            }

            return $v;
        });

        // switch on the service the driver chose
        if (($service['product'] ?? 'delivery') === 'delivery') {
            foreach (['food', 'grocery'] as $mode) {
                \App\Models\DriverServiceMode::updateOrCreate(['driver_id' => $driver->id, 'service_type' => $mode], ['is_active' => true]);
            }
        } else {
            $driver->forceFill(['ride_service_enabled' => true])->save();
            $parcelIds = array_map('intval', $class->parcel_vehicle_type_ids ?? []);
            if ($parcelIds) {
                \App\Models\DriverServiceMode::updateOrCreate(['driver_id' => $driver->id, 'service_type' => 'parcel'], ['is_active' => true]);
                $driver->parcelVehicleTypes()->syncWithPivotValues($parcelIds, ['is_active' => true]);
            }
        }

        return $vehicle;
    }

    /**
     * An admin who approves a service request has already looked at the vehicle papers the driver sent with it, so that
     * approval also gives the driver an approved vehicle (unless they already have one).
     */
    public function ensureFromRequest(User $driver, DriverServiceRequest $req): ?DriverVehicle
    {
        if ($this->current($driver)) {
            return null;
        }
        $class = $this->classForText($req->vehicle_type) ?? DriverVehicleClass::where('slug', 'motorbike-scooter')->first();
        if (! $class) {
            return null;
        }
        $vehicle = DriverVehicle::create([
            'driver_id' => $driver->id, 'driver_vehicle_class_id' => $class->id, 'vehicle_number' => $req->vehicle_number ?: $driver->vehicle_number,
            'make' => $req->answers['vehicle_model'] ?? null, 'year' => isset($req->answers['vehicle_year']) ? (int) $req->answers['vehicle_year'] : null,
            'status' => 'approved', 'reviewed_at' => now(),
        ]);
        $docMap = ['licence_photo' => 'driving-licence', 'rc_photo' => 'rc', 'insurance_photo' => 'insurance', 'vehicle_photo' => 'vehicle-photo'];
        $types = DriverDocumentType::pluck('id', 'slug');
        foreach (($req->documents ?? []) as $key => $path) {
            $slug = $docMap[$key] ?? null;
            if ($slug && isset($types[$slug]) && $path) {
                $exp = $slug === 'driving-licence' ? ($req->answers['licence_expiry'] ?? null) : null;
                DriverVehicleDocument::firstOrCreate(['driver_vehicle_id' => $vehicle->id, 'driver_document_type_id' => $types[$slug]], ['file' => $path, 'status' => 'approved', 'expiry_date' => $exp]);
            }
        }

        return $vehicle;
    }

    /** A driver an admin creates directly gets an approved vehicle from the vehicle they were given. */
    public function ensureForAdminCreated(User $driver): ?DriverVehicle
    {
        if ($this->current($driver)) {
            return null;
        }
        $class = $this->classForText($driver->vehicle_type) ?? DriverVehicleClass::where('slug', 'motorbike-scooter')->first();

        return $class ? DriverVehicle::create(['driver_id' => $driver->id, 'driver_vehicle_class_id' => $class->id, 'vehicle_number' => $driver->vehicle_number, 'status' => 'approved', 'reviewed_at' => now()]) : null;
    }

    // ───────────── carrying today's drivers over ─────────────

    public function classForText(?string $text): ?DriverVehicleClass
    {
        $t = strtolower((string) $text);
        $slug = match (true) {
            $t === '' => null,
            str_contains($t, 'bicycle') || str_contains($t, 'cycle') && ! str_contains($t, 'motor') => 'bicycle',
            str_contains($t, 'truck') || str_contains($t, 'tempo') || str_contains($t, 'pickup') || str_contains($t, 'van') => 'mini-truck',
            str_contains($t, 'cab') || str_contains($t, 'car') || str_contains($t, 'sedan') || str_contains($t, 'suv') => 'cab',
            str_contains($t, 'auto') || str_contains($t, 'rickshaw') => 'auto',
            str_contains($t, 'bike') || str_contains($t, 'scooter') || str_contains($t, 'moto') || str_contains($t, 'electric') || str_contains($t, 'ev') => 'motorbike-scooter',
            default => null,
        };

        return $slug ? DriverVehicleClass::where('slug', $slug)->first() : null;
    }

    /** @return array{created:int, flagged:int} */
    public function carryOver(): array
    {
        $created = 0;
        $flagged = 0;
        if (! DriverVehicleClass::query()->exists()) {
            return compact('created', 'flagged');
        }
        $roleId = DB::table('roles')->where('name', 'delivery_partner')->value('id');
        if (! $roleId) {
            return compact('created', 'flagged');
        }
        $access = new DriverAccess();
        $fallback = DriverVehicleClass::where('slug', 'motorbike-scooter')->first() ?? DriverVehicleClass::orderBy('sort_order')->first();
        $docMap = ['licence_photo' => 'driving-licence', 'rc_photo' => 'rc', 'insurance_photo' => 'insurance', 'vehicle_photo' => 'vehicle-photo'];
        $types = DriverDocumentType::pluck('id', 'slug');

        $driverIds = DB::table('model_has_roles')->where('role_id', $roleId)->where('model_type', User::class)->pluck('model_id');
        User::whereIn('id', $driverIds)->orderBy('id')->each(function (User $driver) use (&$created, &$flagged, $access, $fallback, $docMap, $types) {
            if (DriverVehicle::where('driver_id', $driver->id)->exists()) {
                return;
            }
            $req = DriverServiceRequest::where('driver_id', $driver->id)->where('status', 'approved')->latest('id')->first();
            $class = $this->classForText($driver->vehicle_type) ?? $this->classForText($req?->vehicle_type) ?? $fallback;

            $notes = [];
            if ($access->enabled($driver, 'delivery') && ! $class->allows_delivery) {
                $notes[] = "Works in delivery, but a {$class->name} cannot deliver";
            }
            if ($driver->ride_service_enabled && $class->rideTypes()->isEmpty()) {
                $notes[] = "Takes rides, but a {$class->name} has no ride tiers";
            }
            $parcelIds = $driver->activeParcelVehicleTypes()->pluck('parcel_vehicle_types.id')->map(fn ($i) => (int) $i)->all();
            $notAllowed = array_values(array_filter($parcelIds, fn ($id) => ! $class->allowsParcel($id)));
            if ($notAllowed) {
                $notes[] = 'Approved for parcel types a ' . $class->name . ' does not carry';
            }

            $vehicle = DriverVehicle::create([
                'driver_id' => $driver->id, 'driver_vehicle_class_id' => $class->id, 'vehicle_number' => $driver->vehicle_number ?: $req?->vehicle_number,
                'make' => $req?->answers['vehicle_model'] ?? null, 'year' => isset($req?->answers['vehicle_year']) ? (int) $req->answers['vehicle_year'] : null,
                'status' => 'approved', 'is_legacy' => true, 'needs_review' => (bool) $notes, 'review_note' => $notes ? implode('. ', $notes) . '.' : null,
            ]);
            $created++;
            $flagged += $notes ? 1 : 0;

            foreach (($req?->documents ?? []) as $key => $path) {
                $slug = $docMap[$key] ?? null;
                if ($slug && isset($types[$slug]) && $path) {
                    DriverVehicleDocument::firstOrCreate(['driver_vehicle_id' => $vehicle->id, 'driver_document_type_id' => $types[$slug]], ['file' => $path, 'status' => 'approved']);
                }
            }
        });

        return compact('created', 'flagged');
    }
}
