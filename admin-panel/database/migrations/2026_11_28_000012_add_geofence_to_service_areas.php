<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Service areas become map geofences: a circle (centre + radius) or a drawn polygon, matched on the customer's coordinates. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_areas', function (Blueprint $table) {
            if (! Schema::hasColumn('service_areas', 'radius_km')) {
                $table->decimal('radius_km', 7, 2)->nullable()->after('longitude');
            }
            if (! Schema::hasColumn('service_areas', 'polygon_coordinates')) {
                $table->text('polygon_coordinates')->nullable()->after('radius_km'); // JSON: [{"lat":..,"lng":..}, ...]
            }
        });
    }

    public function down(): void
    {
        Schema::table('service_areas', function (Blueprint $table) {
            foreach (['polygon_coordinates', 'radius_km'] as $c) {
                if (Schema::hasColumn('service_areas', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
