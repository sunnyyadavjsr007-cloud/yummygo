<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parcel_vehicle_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('icon', 64)->default('two_wheeler');
            $table->decimal('max_weight_kg', 8, 2)->default(20);
            $table->decimal('base_fare', 10, 2)->default(50);
            $table->decimal('per_km_fare', 10, 2)->default(8);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::table('parcel_vehicle_types')->insertOrIgnore([
            [
                'name' => '2 Wheeler',
                'slug' => '2-wheeler',
                'icon' => 'two_wheeler',
                'max_weight_kg' => 20,
                'base_fare' => 40,
                'per_km_fare' => 6,
                'sort_order' => 1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Mini Truck',
                'slug' => 'mini-truck',
                'icon' => 'local_shipping',
                'max_weight_kg' => 750,
                'base_fare' => 150,
                'per_km_fare' => 14,
                'sort_order' => 2,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Pickup Truck',
                'slug' => 'pickup-truck',
                'icon' => 'airport_shuttle',
                'max_weight_kg' => 1500,
                'base_fare' => 250,
                'per_km_fare' => 20,
                'sort_order' => 3,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Large Tempo',
                'slug' => 'large-tempo',
                'icon' => 'fire_truck',
                'max_weight_kg' => 3000,
                'base_fare' => 400,
                'per_km_fare' => 28,
                'sort_order' => 4,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('parcel_vehicle_types');
    }
};
