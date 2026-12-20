<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ride money: one settlement per completed ride (fare split into the platform's commission and the driver's earning),
 * and driver withdrawal requests that admin pays out. Cash rides leave the driver holding the fare, so the commission
 * becomes a due; online rides leave the platform holding it, so the earning becomes withdrawable.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('ride_vehicle_types', 'admin_commission_percent')) {
            Schema::table('ride_vehicle_types', function (Blueprint $table) {
                $table->decimal('admin_commission_percent', 5, 2)->nullable()->after('surge_multiplier');
            });
        }

        Schema::create('ride_driver_withdrawals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('status', 20)->default('pending'); // pending, paid, rejected
            $table->json('payout_account')->nullable();       // snapshot of where the money goes
            $table->json('settlement_ids')->nullable();
            $table->string('requested_note', 500)->nullable();
            $table->string('admin_note', 500)->nullable();
            $table->string('reference', 120)->nullable();      // bank / UPI transaction reference
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['driver_id', 'status']);
        });

        Schema::create('ride_driver_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_booking_id')->constrained('ride_bookings')->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
            $table->string('payment_method', 40)->default('cash');
            $table->decimal('gross_fare', 12, 2);
            $table->decimal('commission_percent', 5, 2);
            $table->decimal('admin_commission', 12, 2);
            $table->decimal('driver_earning', 12, 2);
            $table->decimal('cash_collected', 12, 2)->default(0);   // cash ride: what the driver took from the rider
            $table->decimal('owed_to_platform', 12, 2)->default(0); // cash ride: the commission the driver owes
            $table->string('status', 20)->default('pending');       // pending, requested, settled
            $table->foreignId('withdrawal_id')->nullable()->constrained('ride_driver_withdrawals')->nullOnDelete();
            $table->timestamp('settled_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->unique('ride_booking_id');
            $table->index(['driver_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ride_driver_settlements');
        Schema::dropIfExists('ride_driver_withdrawals');
        if (Schema::hasColumn('ride_vehicle_types', 'admin_commission_percent')) {
            Schema::table('ride_vehicle_types', fn (Blueprint $t) => $t->dropColumn('admin_commission_percent'));
        }
    }
};
