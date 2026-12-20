<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ride_vehicle_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->decimal('base_fare', 10, 2)->default(40);
            $table->decimal('per_km_fare', 10, 2)->default(12);
            $table->decimal('per_minute_fare', 10, 2)->default(0);
            $table->decimal('minimum_fare', 10, 2)->default(40);
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ride_vehicle_types');
    }
};
