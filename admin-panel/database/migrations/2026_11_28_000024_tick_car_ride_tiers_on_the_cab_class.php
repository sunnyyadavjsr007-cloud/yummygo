<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The starting Cab class matched ride types by the name "Cab". A platform whose car tiers are called Sedan, SUV or Premium
 * would leave the Cab class with no rides, so car-like tiers are ticked for it when it has none. Admin can change it any time.
 */
return new class extends Migration {
    public function up(): void
    {
        $cab = DB::table('driver_vehicle_classes')->where('slug', 'cab')->first();
        if (! $cab || ! empty(json_decode($cab->ride_vehicle_type_ids ?: '[]', true))) {
            return;
        }

        $ids = DB::table('ride_vehicle_types')->get(['id', 'name'])
            ->filter(fn ($t) => preg_match('/sedan|suv|cab|car|premium|prime|xl|taxi|mini|hatch/i', $t->name) && ! preg_match('/bike|moto|auto|rickshaw|scooter/i', $t->name))
            ->pluck('id')->map(fn ($i) => (int) $i)->values()->all();

        if ($ids) {
            DB::table('driver_vehicle_classes')->where('id', $cab->id)->update(['ride_vehicle_type_ids' => json_encode($ids), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // nothing to undo: admin may have edited the class since
    }
};
