<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ride_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ride_vehicle_type_id')->nullable()->constrained('ride_vehicle_types')->nullOnDelete();
            $table->string('pickup_address');
            $table->decimal('pickup_lat', 11, 8)->nullable();
            $table->decimal('pickup_lng', 11, 8)->nullable();
            $table->string('drop_address');
            $table->decimal('drop_lat', 11, 8)->nullable();
            $table->decimal('drop_lng', 11, 8)->nullable();
            $table->decimal('distance_km', 10, 2)->default(0);
            $table->unsignedInteger('duration_min')->default(0);
            $table->decimal('fare', 10, 2)->default(0);
            $table->string('payment_method')->default('cash');
            $table->string('payment_status')->default('pending');
            $table->string('status')->default('pending')->index();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ride_bookings');
    }
};
