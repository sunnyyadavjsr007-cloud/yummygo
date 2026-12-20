<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ride vehicle tiers get a picture (like parcel vehicles already have), shown in the customer app tier list. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ride_vehicle_types', 'image')) {
            Schema::table('ride_vehicle_types', function (Blueprint $table) {
                $table->string('image', 2048)->nullable()->after('icon');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ride_vehicle_types', 'image')) {
            Schema::table('ride_vehicle_types', fn (Blueprint $table) => $table->dropColumn('image'));
        }
    }
};
