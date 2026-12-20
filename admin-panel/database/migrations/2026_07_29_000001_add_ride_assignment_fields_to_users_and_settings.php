<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'ride_service_enabled')) {
                $table->boolean('ride_service_enabled')->default(false)->after('driver_delivery_radius_km')->index();
            }

            if (! Schema::hasColumn('users', 'driver_ride_radius_km')) {
                $table->decimal('driver_ride_radius_km', 8, 2)->nullable()->after('ride_service_enabled');
            }
        });

        foreach ([
            ['ride_auto_assignment_enabled', '1', 'boolean', 'Automatically assign eligible subscribed drivers to ride bookings.'],
            ['ride_auto_assignment_radius_km', '8', 'number', 'Default pickup radius in kilometers for ride driver assignment.'],
            ['ride_max_active_bookings_per_driver', '1', 'number', 'Maximum active ride bookings a driver can hold.'],
        ] as [$key, $value, $type, $description]) {
            DB::table('app_settings')->updateOrInsert(
                ['key' => $key],
                [
                    'value' => $value,
                    'type' => $type,
                    'description' => $description,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['driver_ride_radius_km', 'ride_service_enabled'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        DB::table('app_settings')
            ->whereIn('key', [
                'ride_auto_assignment_enabled',
                'ride_auto_assignment_radius_km',
                'ride_max_active_bookings_per_driver',
            ])
            ->delete();
    }
};
