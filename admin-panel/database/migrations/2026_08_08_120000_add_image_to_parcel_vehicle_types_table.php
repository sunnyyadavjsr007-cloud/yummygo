<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parcel_vehicle_types', function (Blueprint $table) {
            if (! Schema::hasColumn('parcel_vehicle_types', 'image')) {
                $table->string('image')->nullable()->after('icon');
            }
        });
    }

    public function down(): void
    {
        Schema::table('parcel_vehicle_types', function (Blueprint $table) {
            if (Schema::hasColumn('parcel_vehicle_types', 'image')) {
                $table->dropColumn('image');
            }
        });
    }
};