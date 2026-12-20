<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Service marketplace, Milestone 1: shared infrastructure only.
 * - areas the marketplace serves (city > area),
 * - idempotency keys (a repeated request returns the first answer, never a second booking/payment),
 * - transactional outbox (events are delivered after commit, a failed push never rolls a booking back),
 * - webhook events (a repeated gateway webhook is recognised),
 * - admin activity log (overrides need a reason),
 * - the three marketplace roles.
 * Purely additive and reversible. No existing table is changed.
 */
return new class extends Migration
{
    private const ROLES = ['service_provider', 'service_provider_staff', 'service_technician'];

    public function up(): void
    {
        if (! Schema::hasTable('service_cities')) {
            Schema::create('service_cities', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('state')->nullable();
                $table->string('country', 80)->default('India');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['name', 'state']);
            });
        }

        if (! Schema::hasTable('service_areas')) {
            Schema::create('service_areas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('city_id')->constrained('service_cities')->cascadeOnDelete();
                $table->string('name');
                $table->string('area_type', 20)->default('zone'); // city | zone | pincode
                $table->string('postal_code', 12)->nullable()->index();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->index(['city_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('service_idempotency_keys')) {
            Schema::create('service_idempotency_keys', function (Blueprint $table) {
                $table->id();
                $table->string('scope', 60);            // e.g. booking.create, payment.capture
                $table->string('key', 120);
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('request_hash', 64);
                $table->unsignedSmallInteger('status_code')->nullable();
                $table->json('response')->nullable();
                $table->timestamp('expires_at')->index();
                $table->timestamps();
                $table->unique(['scope', 'key']);
            });
        }

        if (! Schema::hasTable('service_outbox_events')) {
            Schema::create('service_outbox_events', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('event_type', 80);
                $table->string('aggregate_type', 60)->nullable();
                $table->unsignedBigInteger('aggregate_id')->nullable();
                $table->json('payload');
                $table->string('status', 20)->default('pending'); // pending | processing | done | failed
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->timestamp('available_at')->useCurrent();
                $table->timestamp('processed_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();
                $table->index(['status', 'available_at']);
                $table->index(['aggregate_type', 'aggregate_id']);
            });
        }

        if (! Schema::hasTable('service_webhook_events')) {
            Schema::create('service_webhook_events', function (Blueprint $table) {
                $table->id();
                $table->string('gateway', 40);
                $table->string('event_id', 120);
                $table->string('event_type', 80)->nullable();
                $table->boolean('signature_valid')->default(false);
                $table->json('payload')->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();
                $table->unique(['gateway', 'event_id']);
            });
        }

        if (! Schema::hasTable('service_admin_activity_logs')) {
            Schema::create('service_admin_activity_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 80);
                $table->string('subject_type', 60)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->string('reason', 500)->nullable();
                $table->json('before')->nullable();
                $table->json('after')->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamps();
                $table->index(['subject_type', 'subject_id']);
                $table->index('admin_id');
            });
        }

        if (Schema::hasTable('roles')) {
            foreach (self::ROLES as $name) {
                $exists = DB::table('roles')->where('name', $name)->where('guard_name', 'web')->exists();
                if (! $exists) {
                    DB::table('roles')->insert([
                        'name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('roles')) {
            $ids = DB::table('roles')->whereIn('name', self::ROLES)->pluck('id');
            if (Schema::hasTable('model_has_roles')) {
                DB::table('model_has_roles')->whereIn('role_id', $ids)->delete();
            }
            if (Schema::hasTable('role_has_permissions')) {
                DB::table('role_has_permissions')->whereIn('role_id', $ids)->delete();
            }
            DB::table('roles')->whereIn('id', $ids)->delete();
        }

        Schema::dropIfExists('service_admin_activity_logs');
        Schema::dropIfExists('service_webhook_events');
        Schema::dropIfExists('service_outbox_events');
        Schema::dropIfExists('service_idempotency_keys');
        Schema::dropIfExists('service_areas');
        Schema::dropIfExists('service_cities');
    }
};
