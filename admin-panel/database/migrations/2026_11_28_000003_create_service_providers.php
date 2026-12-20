<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service marketplace, Milestone 3: providers (individuals and businesses), KYC, listings, areas, hours and staff.
 * New tables only. Sensitive values (document numbers, bank account numbers) are stored encrypted by the models;
 * files live on the private disk. Reversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('service_providers')) {
            Schema::create('service_providers', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                // one provider profile per user; a user is never deleted from under their provider history
                $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
                $table->string('provider_type', 20);                    // individual | business
                $table->string('display_name');                          // person or business name shown to customers
                $table->string('owner_name')->nullable();
                $table->text('bio')->nullable();
                $table->string('phone', 32)->nullable();
                $table->string('email')->nullable();
                $table->string('photo')->nullable();
                $table->string('address_line', 500)->nullable();
                $table->string('city', 120)->nullable();
                $table->string('state', 120)->nullable();
                $table->string('postal_code', 12)->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->unsignedSmallInteger('experience_years')->nullable();
                $table->text('qualifications')->nullable();
                $table->string('status', 20)->default('draft')->index(); // ProviderStatus
                $table->text('status_reason')->nullable();                // why rejected / suspended
                $table->timestamp('submitted_at')->nullable();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['provider_type', 'status']);
            });
        }

        if (! Schema::hasTable('service_provider_documents')) {
            Schema::create('service_provider_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('provider_id')->constrained('service_providers')->cascadeOnDelete();
                $table->string('document_type', 40);
                $table->text('encrypted_document_number')->nullable();
                $table->string('file_path');                             // private disk
                $table->string('original_name')->nullable();
                $table->string('status', 20)->default('pending');        // pending | verified | rejected
                $table->string('rejection_reason', 500)->nullable();
                $table->unsignedBigInteger('verified_by')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->timestamps();
                $table->unique(['provider_id', 'document_type']);
            });
        }

        if (! Schema::hasTable('service_provider_business')) {
            Schema::create('service_provider_business', function (Blueprint $table) {
                $table->id();
                $table->foreignId('provider_id')->unique()->constrained('service_providers')->cascadeOnDelete();
                $table->string('legal_name');
                $table->string('registration_number', 60)->nullable();
                $table->string('gst_number', 20)->nullable();
                $table->string('pan_number', 12)->nullable();
                $table->string('business_address', 500)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('service_provider_bank_accounts')) {
            Schema::create('service_provider_bank_accounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('provider_id')->unique()->constrained('service_providers')->cascadeOnDelete();
                $table->string('account_holder');
                $table->text('encrypted_account_number');
                $table->string('ifsc', 20);
                $table->string('bank_name')->nullable();
                $table->string('status', 20)->default('pending');        // pending | verified | rejected
                $table->string('rejection_reason', 500)->nullable();
                $table->unsignedBigInteger('verified_by')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->timestamps();
            });
        }

        // A provider's offer of a catalog service. Approved separately from the provider account.
        if (! Schema::hasTable('service_provider_services')) {
            Schema::create('service_provider_services', function (Blueprint $table) {
                $table->id();
                $table->foreignId('provider_id')->constrained('service_providers')->cascadeOnDelete();
                $table->foreignId('service_id')->constrained('service_catalog_items')->restrictOnDelete();
                $table->decimal('provider_price', 12, 2);                // base / per-hour price, or inspection fee for quotation services
                $table->json('pricing_config')->nullable();
                $table->string('approval_status', 20)->default('pending')->index(); // ListingStatus
                $table->boolean('is_active')->default(true);
                $table->string('rejection_reason', 500)->nullable();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->unique(['provider_id', 'service_id']);
                // explicit short name: the generated one exceeds MariaDB's 64-character identifier limit
                $table->index(['service_id', 'approval_status', 'is_active'], 'sps_service_status_active_idx');
            });
        }

        if (! Schema::hasTable('service_provider_service_areas')) {
            Schema::create('service_provider_service_areas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('provider_id')->constrained('service_providers')->cascadeOnDelete();
                $table->foreignId('area_id')->constrained('service_areas')->cascadeOnDelete();
                $table->unsignedSmallInteger('travel_radius_km')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['provider_id', 'area_id']);
            });
        }

        if (! Schema::hasTable('service_provider_availability')) {
            Schema::create('service_provider_availability', function (Blueprint $table) {
                $table->id();
                $table->foreignId('provider_id')->constrained('service_providers')->cascadeOnDelete();
                $table->unsignedTinyInteger('weekday');                   // 0 = Sunday ... 6 = Saturday
                $table->time('start_time');
                $table->time('end_time');
                $table->boolean('is_available')->default(true);
                $table->timestamps();
                $table->index(['provider_id', 'weekday']);
            });
        }

        if (! Schema::hasTable('service_provider_holidays')) {
            Schema::create('service_provider_holidays', function (Blueprint $table) {
                $table->id();
                $table->foreignId('provider_id')->constrained('service_providers')->cascadeOnDelete();
                $table->dateTime('start_at');
                $table->dateTime('end_at');
                $table->string('reason')->nullable();
                $table->timestamps();
                $table->index(['provider_id', 'start_at']);
            });
        }

        if (! Schema::hasTable('service_provider_staff')) {
            Schema::create('service_provider_staff', function (Blueprint $table) {
                $table->id();
                $table->foreignId('provider_id')->constrained('service_providers')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('staff_role', 20)->default('dispatcher');  // manager | dispatcher | technician
                $table->string('status', 20)->default('active');          // active | inactive
                $table->timestamps();
                $table->unique(['provider_id', 'user_id']);
                $table->index('user_id');
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'service_provider_staff', 'service_provider_holidays', 'service_provider_availability',
            'service_provider_service_areas', 'service_provider_services', 'service_provider_bank_accounts',
            'service_provider_business', 'service_provider_documents', 'service_providers',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
