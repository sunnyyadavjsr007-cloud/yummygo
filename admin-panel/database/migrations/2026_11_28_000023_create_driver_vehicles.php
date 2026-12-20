<?php

use App\Services\DriverVehicles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 3 of the driver vehicle plan: each driver registers one vehicle of a class, and admin reviews its documents.
 * Existing drivers are carried over as approved vehicles; those that break the new rules are flagged for review, not cut off.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('driver_vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('driver_vehicle_class_id')->constrained('driver_vehicle_classes');
            $table->string('vehicle_number', 40)->nullable();
            $table->string('make', 80)->nullable();
            $table->string('model', 80)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('status', 20)->default('pending'); // pending, approved, rejected, suspended, replaced
            $table->string('status_reason', 255)->nullable();   // why it was rejected or suspended
            $table->boolean('is_legacy')->default(false);       // carried over from before vehicles existed
            $table->boolean('needs_review')->default(false);    // it breaks a rule of its class: admin decides
            $table->string('review_note', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['driver_id', 'status']);
            $table->index(['status', 'needs_review']);
        });

        Schema::create('driver_vehicle_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_vehicle_id')->constrained('driver_vehicles')->cascadeOnDelete();
            $table->foreignId('driver_document_type_id')->constrained('driver_document_types')->cascadeOnDelete();
            $table->string('file', 255)->nullable();
            $table->string('number', 80)->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('status', 20)->default('pending');  // pending, approved, rejected
            $table->string('reject_reason', 255)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['driver_vehicle_id', 'driver_document_type_id'], 'vehicle_document_unique');
            $table->index(['status', 'expiry_date']);
        });

        (new DriverVehicles())->carryOver();
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_vehicle_documents');
        Schema::dropIfExists('driver_vehicles');
    }
};
