<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 5, slice 3: the arrival code. When the technician sets off, the customer is given a short code; the
 * technician must enter it on arrival before work can start. The code is stored ENCRYPTED (the customer's app has to be
 * able to show it), is never sent to the technician, expires, and has a limited number of wrong attempts.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('service_booking_arrival_codes')) {
            return;
        }
        Schema::create('service_booking_arrival_codes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id');
            $table->text('code_encrypted');
            $table->timestamp('expires_at');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique('booking_id', 'sbac_booking_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_booking_arrival_codes');
    }
};
