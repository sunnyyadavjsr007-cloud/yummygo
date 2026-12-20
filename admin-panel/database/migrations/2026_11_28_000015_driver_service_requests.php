<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A driver asks to work in a service (delivery, or ride and parcel) and an admin approves. Approving switches on the
 * settings the platform already uses (service modes, ride switch), so these rows are only the request and its decision.
 * Also removes the paid-plan tables of an earlier design, which were never used.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['driver_subscription_events', 'driver_subscriptions', 'driver_plans'] as $t) {
            Schema::dropIfExists($t);
        }

        if (! Schema::hasTable('driver_service_requests')) {
            Schema::create('driver_service_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('driver_id');
                $table->string('product', 20);                       // delivery | ride_parcel
                $table->string('status', 20)->default('requested');  // requested | approved | rejected
                $table->string('message', 500)->nullable();          // what the driver wrote
                $table->string('vehicle_type', 80)->nullable();
                $table->string('vehicle_number', 40)->nullable();
                $table->string('decision_note', 255)->nullable();    // admin's reason (required to reject)
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();
                $table->index(['driver_id', 'product', 'status'], 'dsr_driver_product_status_idx');
                $table->index(['status', 'created_at'], 'dsr_status_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_service_requests');
    }
};
