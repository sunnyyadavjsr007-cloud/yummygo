<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Customer rates the driver after a completed trip (1-5 stars + optional feedback). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ride_bookings')) {
            return;
        }

        Schema::table('ride_bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('ride_bookings', 'customer_rating')) {
                $table->unsignedTinyInteger('customer_rating')->nullable();
            }
            if (! Schema::hasColumn('ride_bookings', 'customer_feedback')) {
                $table->string('customer_feedback', 500)->nullable();
            }
            if (! Schema::hasColumn('ride_bookings', 'rated_at')) {
                $table->timestamp('rated_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ride_bookings')) {
            return;
        }

        Schema::table('ride_bookings', function (Blueprint $table) {
            foreach (['customer_rating', 'customer_feedback', 'rated_at'] as $col) {
                if (Schema::hasColumn('ride_bookings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
