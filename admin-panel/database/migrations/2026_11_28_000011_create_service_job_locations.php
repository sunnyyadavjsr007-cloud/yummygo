<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 8: where the technician is while on the way to a job. Points are kept briefly (they are personal data),
 * shown only to that booking's customer while the technician is travelling, and then deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('service_job_locations')) {
            return;
        }
        Schema::create('service_job_locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('technician_id');
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->timestamp('recorded_at');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['booking_id', 'id'], 'sjl_booking_idx');
            $table->index('recorded_at', 'sjl_recorded_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_job_locations');
    }
};
