<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parcel_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('parcel_orders', 'parcel_vehicle_type_id')) {
                $table->foreignId('parcel_vehicle_type_id')
                    ->nullable()
                    ->after('order_id')
                    ->constrained('parcel_vehicle_types')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('parcel_orders', function (Blueprint $table) {
            if (Schema::hasColumn('parcel_orders', 'parcel_vehicle_type_id')) {
                $table->dropConstrainedForeignId('parcel_vehicle_type_id');
            }
        });
    }
};
