<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Production shipped with every ride tier on the same placeholder fare (base 40, 12/km), so Bike, Auto,
 * Sedan and SUV all quoted the same price. If - and only if - the tiers are still identical (never edited
 * by an admin), give them sensible, distinct starting rates. Anything an admin already customised is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ride_vehicle_types')) {
            return;
        }

        $rows = DB::table('ride_vehicle_types')->get();
        if ($rows->count() < 2) {
            return;
        }

        $untouched = $rows->pluck('base_fare')->map(fn ($v) => (float) $v)->unique()->count() === 1
            && $rows->pluck('per_km_fare')->map(fn ($v) => (float) $v)->unique()->count() === 1;
        if (! $untouched) {
            return;
        }

        //            base, per km, per min, minimum, seats, eta
        $rates = [
            'bike'      => [20, 8, 1.0, 25, 1, 3],
            'auto'      => [30, 12, 1.5, 35, 3, 5],
            'sedan'     => [50, 14, 1.5, 60, 4, 6],
            'cab-mini'  => [50, 14, 1.5, 60, 4, 6],
            'suv'       => [70, 18, 2.0, 90, 6, 8],
            'cab-prime' => [70, 18, 2.0, 90, 4, 8],
        ];

        foreach ($rows as $row) {
            $key = strtolower((string) $row->slug);
            if (! isset($rates[$key])) {
                continue;
            }
            [$base, $km, $min, $minFare, $seats, $eta] = $rates[$key];
            DB::table('ride_vehicle_types')->where('id', $row->id)->update([
                'base_fare' => $base,
                'per_km_fare' => $km,
                'per_minute_fare' => $min,
                'minimum_fare' => $minFare,
                'capacity' => $seats,
                'eta_mins' => $eta,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Data-only migration; nothing to roll back.
    }
};
