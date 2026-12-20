<?php

namespace Tests\Concerns;

use App\Models\DriverVehicle;
use App\Models\DriverVehicleClass;
use App\Models\ParcelVehicleType;
use App\Models\RideVehicleType;
use App\Models\User;

/** Gives a test driver an approved vehicle whose class may do everything that exists right now (delivery, every ride tier, every parcel type). */
trait GivesDriversVehicles
{
    protected function giveVehicle(User $driver, bool $delivery = true): DriverVehicle
    {
        $class = DriverVehicleClass::firstOrCreate(['slug' => 'test-any'], ['name' => 'Test Any', 'is_active' => true]);
        $class->update([
            'allows_delivery' => $delivery,
            'ride_vehicle_type_ids' => RideVehicleType::pluck('id')->map(fn ($i) => (int) $i)->all(),
            'parcel_vehicle_type_ids' => ParcelVehicleType::pluck('id')->map(fn ($i) => (int) $i)->all(),
            'document_type_ids' => [],
        ]);

        return DriverVehicle::updateOrCreate(['driver_id' => $driver->id, 'status' => 'approved'], ['driver_vehicle_class_id' => $class->id, 'vehicle_number' => 'MH12 TEST 1']);
    }

    /** Call again after creating ride or parcel types, so the test class covers them. */
    protected function refreshTestVehicles(): void
    {
        DriverVehicleClass::where('slug', 'test-any')->first()?->update([
            'ride_vehicle_type_ids' => RideVehicleType::pluck('id')->map(fn ($i) => (int) $i)->all(),
            'parcel_vehicle_type_ids' => ParcelVehicleType::pluck('id')->map(fn ($i) => (int) $i)->all(),
        ]);
    }
}
