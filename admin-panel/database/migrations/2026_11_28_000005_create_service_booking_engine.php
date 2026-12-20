<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service marketplace, Milestone 4: the booking engine.
 *
 * `service_bookings` already exists (the legacy single-flow bookings, 0 rows on production). It is EXTENDED with plain
 * indexed columns (no foreign keys on existing tables, see the catalog migration) and an `engine` marker so legacy
 * and marketplace bookings can be told apart. Everything else is new.
 *
 * Index and constraint names are explicit and short: MariaDB limits identifiers to 64 characters.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::table('service_bookings', function (Blueprint $table) {
            $add = fn (string $col, callable $fn) => Schema::hasColumn('service_bookings', $col) ?: $fn();
            $add('engine', fn () => $table->string('engine', 12)->default('legacy')->index());          // legacy | marketplace
            $add('uuid', fn () => $table->uuid('uuid')->nullable()->unique());
            $add('provider_id', fn () => $table->unsignedBigInteger('provider_id')->nullable()->index());
            $add('technician_id', fn () => $table->unsignedBigInteger('technician_id')->nullable()->index());
            $add('booking_type', fn () => $table->string('booking_type', 20)->nullable());
            $add('variant_id', fn () => $table->unsignedBigInteger('variant_id')->nullable());
            $add('package_id', fn () => $table->unsignedBigInteger('package_id')->nullable());
            $add('scheduled_at', fn () => $table->dateTime('scheduled_at')->nullable()->index());
            $add('ends_at', fn () => $table->dateTime('ends_at')->nullable());
            $add('duration_minutes', fn () => $table->unsignedInteger('duration_minutes')->nullable());
            $add('hours', fn () => $table->decimal('hours', 6, 2)->nullable());
            $add('subtotal', fn () => $table->decimal('subtotal', 12, 2)->default(0));
            $add('discount', fn () => $table->decimal('discount', 12, 2)->default(0));
            $add('tax', fn () => $table->decimal('tax', 12, 2)->default(0));
            $add('total', fn () => $table->decimal('total', 12, 2)->default(0));
            $add('advance_amount', fn () => $table->decimal('advance_amount', 12, 2)->default(0));
            $add('tax_inclusive', fn () => $table->boolean('tax_inclusive')->default(false));
            $add('dispatch_mode', fn () => $table->string('dispatch_mode', 20)->default('auto'));        // auto | customer_selected
            $add('allow_fallback', fn () => $table->boolean('allow_fallback')->default(true));
            $add('address_snapshot', fn () => $table->json('address_snapshot')->nullable());
            $add('policy_snapshot', fn () => $table->json('policy_snapshot')->nullable());
            $add('pricing_snapshot', fn () => $table->json('pricing_snapshot')->nullable());
            $add('needs_ops', fn () => $table->boolean('needs_ops')->default(false)->index());
            $add('ops_reason', fn () => $table->string('ops_reason', 255)->nullable());
            $add('confirmed_at', fn () => $table->timestamp('confirmed_at')->nullable());
            $add('closed_at', fn () => $table->timestamp('closed_at')->nullable());
        });

        // our own table: a plain column is fine (capacity = how many jobs a provider can run at the same time)
        if (! Schema::hasColumn('service_providers', 'max_concurrent_jobs')) {
            Schema::table('service_providers', function (Blueprint $table) {
                $table->unsignedSmallInteger('max_concurrent_jobs')->default(1);
            });
        }

        if (! Schema::hasTable('service_booking_items')) {
            Schema::create('service_booking_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_id')->constrained('service_bookings')->cascadeOnDelete();
                $table->string('item_type', 20);                 // base | variant | package | hourly | addon | visit | inspection
                $table->unsignedBigInteger('item_id')->nullable();
                $table->string('name_snapshot');
                $table->decimal('quantity', 8, 2)->default(1);
                $table->decimal('unit_price', 12, 2);
                $table->decimal('total', 12, 2);
                $table->json('snapshot')->nullable();            // e.g. a package's included services at booking time
                $table->timestamps();
                $table->index('booking_id', 'sbi_booking_idx');
            });
        }

        if (! Schema::hasTable('service_booking_answers')) {
            Schema::create('service_booking_answers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_id')->constrained('service_bookings')->cascadeOnDelete();
                $table->unsignedBigInteger('question_id')->nullable();
                $table->string('question_snapshot', 255);
                $table->text('answer');
                $table->timestamps();
                $table->index('booking_id', 'sba_booking_idx');
            });
        }

        if (! Schema::hasTable('service_booking_status_logs')) {
            Schema::create('service_booking_status_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_id')->constrained('service_bookings')->cascadeOnDelete();
                $table->string('from_status', 40)->nullable();
                $table->string('to_status', 40);
                $table->unsignedBigInteger('changed_by')->nullable();
                $table->string('actor_type', 20)->default('system'); // customer | provider | technician | admin | system
                $table->string('reason', 500)->nullable();
                $table->timestamps();
                $table->index(['booking_id', 'id'], 'sbsl_booking_idx');
            });
        }

        if (! Schema::hasTable('service_booking_cancellations')) {
            Schema::create('service_booking_cancellations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_id')->unique('sbc_booking_unique')->constrained('service_bookings')->cascadeOnDelete();
                $table->unsignedBigInteger('cancelled_by')->nullable();
                $table->string('actor_type', 20);
                $table->string('reason', 500)->nullable();
                $table->decimal('cancellation_fee', 12, 2)->default(0);
                $table->decimal('refund_amount', 12, 2)->default(0);  // what is owed back; the refund itself is tracked separately (M6)
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('service_booking_reschedules')) {
            Schema::create('service_booking_reschedules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_id')->constrained('service_bookings')->cascadeOnDelete();
                $table->dateTime('old_start');
                $table->dateTime('new_start');
                $table->unsignedBigInteger('requested_by')->nullable();
                $table->string('actor_type', 20);
                $table->string('status', 20)->default('applied');
                $table->timestamps();
                $table->index('booking_id', 'sbr_booking_idx');
            });
        }

        if (! Schema::hasTable('service_dispatch_rounds')) {
            Schema::create('service_dispatch_rounds', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_id')->constrained('service_bookings')->cascadeOnDelete();
                $table->unsignedSmallInteger('round_number');
                $table->dateTime('started_at');
                $table->dateTime('expires_at');
                $table->string('status', 20)->default('open');       // open | accepted | exhausted | cancelled
                $table->timestamps();
                $table->unique(['booking_id', 'round_number'], 'sdr_booking_round_unique');
            });
        }

        if (! Schema::hasTable('service_dispatch_offers')) {
            Schema::create('service_dispatch_offers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('round_id')->constrained('service_dispatch_rounds')->cascadeOnDelete();
                $table->foreignId('booking_id')->constrained('service_bookings')->cascadeOnDelete();
                $table->foreignId('provider_id')->constrained('service_providers')->cascadeOnDelete();
                $table->dateTime('offered_at');
                $table->dateTime('expires_at');
                $table->string('response_status', 20)->default('offered'); // OfferStatus
                $table->dateTime('responded_at')->nullable();
                $table->string('response_reason', 255)->nullable();
                $table->timestamps();
                $table->unique(['round_id', 'provider_id'], 'sdo_round_provider_unique');
                $table->index(['provider_id', 'response_status'], 'sdo_provider_status_idx');
                $table->index(['booking_id', 'provider_id'], 'sdo_booking_provider_idx');
            });
        }

        if (! Schema::hasTable('service_booking_assignments')) {
            Schema::create('service_booking_assignments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_id')->constrained('service_bookings')->cascadeOnDelete();
                $table->foreignId('provider_id')->constrained('service_providers')->cascadeOnDelete();
                $table->unsignedBigInteger('technician_id')->nullable();   // technician profiles arrive with M5
                $table->unsignedBigInteger('assigned_by')->nullable();
                $table->string('assigned_via', 20);                        // offer | admin | customer_choice
                $table->timestamp('accepted_at')->nullable();
                $table->string('status', 20)->default('active');           // active | released | completed
                // 1 while active, NULL once released: with the unique key below, a booking can have only ONE active assignment
                // (NULLs do not collide), which works on MariaDB where partial unique indexes do not exist.
                $table->unsignedTinyInteger('is_active')->nullable()->default(1);
                $table->string('released_reason', 255)->nullable();
                $table->timestamp('released_at')->nullable();
                $table->timestamps();
                $table->unique(['booking_id', 'is_active'], 'sba_one_active_unique');
                $table->index('provider_id', 'sba_provider_idx');
            });
        }

        if (! Schema::hasTable('service_slot_reservations')) {
            Schema::create('service_slot_reservations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('provider_id')->constrained('service_providers')->cascadeOnDelete();
                $table->unsignedBigInteger('technician_id')->nullable();
                $table->foreignId('booking_id')->constrained('service_bookings')->cascadeOnDelete();
                $table->dateTime('slot_start');
                $table->dateTime('slot_end');
                $table->dateTime('expires_at')->nullable();      // an unpaid hold lapses; NULL once the booking is confirmed
                $table->string('status', 20)->default('active'); // active | released | consumed
                $table->timestamps();
                $table->index(['provider_id', 'status', 'slot_start', 'slot_end'], 'ssr_provider_window_idx');
                $table->index('booking_id', 'ssr_booking_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['service_slot_reservations', 'service_booking_assignments', 'service_dispatch_offers', 'service_dispatch_rounds',
            'service_booking_reschedules', 'service_booking_cancellations', 'service_booking_status_logs',
            'service_booking_answers', 'service_booking_items'] as $t) {
            Schema::dropIfExists($t);
        }

        if (Schema::hasColumn('service_providers', 'max_concurrent_jobs')) {
            Schema::table('service_providers', fn (Blueprint $t) => $t->dropColumn('max_concurrent_jobs'));
        }

        Schema::table('service_bookings', function (Blueprint $table) {
            foreach ([['engine'], ['uuid'], ['provider_id'], ['technician_id'], ['scheduled_at'], ['needs_ops']] as $cols) {
                try {
                    $table->dropIndex($cols);
                } catch (\Throwable) {
                }
            }
            try {
                $table->dropUnique(['uuid']);
            } catch (\Throwable) {
            }
        });
        Schema::table('service_bookings', function (Blueprint $table) {
            $drop = array_values(array_filter([
                'engine', 'uuid', 'provider_id', 'technician_id', 'booking_type', 'variant_id', 'package_id', 'scheduled_at', 'ends_at',
                'duration_minutes', 'hours', 'subtotal', 'discount', 'tax', 'total', 'advance_amount', 'tax_inclusive', 'dispatch_mode',
                'allow_fallback', 'address_snapshot', 'policy_snapshot', 'pricing_snapshot', 'needs_ops', 'ops_reason', 'confirmed_at', 'closed_at',
            ], fn ($c) => Schema::hasColumn('service_bookings', $c)));
            if ($drop) {
                $table->dropColumn($drop);
            }
        });
    }
};
