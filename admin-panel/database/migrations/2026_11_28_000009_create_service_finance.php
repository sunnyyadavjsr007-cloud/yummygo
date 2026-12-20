<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 6: money. Every amount here is an integer number of paise (never a float).
 *  - payments:   one attempt to pay for a booking online, with the gateway's references.
 *  - refunds:    money going back to a customer (tracked on its own: cancelling is not refunding).
 *  - ledger:     an append-only record of every money movement; rows are never changed or deleted.
 *  - commission rules: what the platform keeps (default, per service, per provider, or both).
 *  - earnings:   what one completed booking is worth to its provider, and when it becomes payable.
 *  - payouts:    money paid to a provider, made up of earnings.
 * Index names are explicit and short (MariaDB allows 64 characters).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('service_payments')) {
            Schema::create('service_payments', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->unsignedBigInteger('booking_id');
                $table->unsignedBigInteger('user_id');
                $table->string('gateway', 30);
                $table->unsignedBigInteger('amount_minor');
                $table->string('currency', 3)->default('INR');
                $table->string('status', 20)->default('pending');      // pending | paid | failed | expired | cancelled
                $table->string('gateway_order_id', 120)->nullable();
                $table->string('gateway_payment_id', 120)->nullable();
                $table->string('webhook_event_id', 120)->nullable();
                $table->json('client_payload')->nullable();            // what the app needs to open the gateway (never secrets)
                $table->json('gateway_payload')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
                $table->index(['booking_id', 'status'], 'spay_booking_status_idx');
                $table->unique(['gateway', 'gateway_order_id'], 'spay_gateway_order_uq');
                $table->unique(['gateway', 'gateway_payment_id'], 'spay_gateway_payment_uq');
            });
        }

        if (! Schema::hasTable('service_refunds')) {
            Schema::create('service_refunds', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('booking_id');
                $table->unsignedBigInteger('payment_id')->nullable();
                $table->unsignedBigInteger('amount_minor');
                $table->string('status', 20)->default('pending');      // RefundStatus
                $table->string('reason', 255)->nullable();
                $table->string('initiated_by', 20)->default('system'); // system | admin
                $table->unsignedBigInteger('initiated_by_id')->nullable();
                $table->string('gateway_refund_id', 120)->nullable();
                $table->string('failure_reason', 255)->nullable();
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->timestamp('processed_at')->nullable();
                $table->string('dedupe_key', 120)->nullable();         // one automatic refund per cause
                $table->timestamps();
                $table->index(['booking_id', 'status'], 'sref_booking_status_idx');
                $table->index('status', 'sref_status_idx');
                $table->unique('dedupe_key', 'sref_dedupe_uq');
            });
        }

        if (! Schema::hasTable('service_ledger_entries')) {
            Schema::create('service_ledger_entries', function (Blueprint $table) {
                $table->id();
                $table->string('unique_key', 120)->unique();           // the same event can never be booked twice
                $table->unsignedBigInteger('booking_id')->nullable();
                $table->string('account', 20);                         // escrow (money we hold) | provider (what we owe them) | revenue (our income)
                $table->unsignedBigInteger('account_id')->nullable();  // provider id for provider entries
                $table->string('entry_type', 30);                      // payment | refund | commission | earning | cash_collected | cancellation_fee | payout | reversal | adjustment
                $table->string('direction', 6);                        // credit | debit (from the account's point of view)
                $table->bigInteger('amount_minor');
                $table->string('currency', 3)->default('INR');
                $table->string('ref_type', 30)->nullable();
                $table->unsignedBigInteger('ref_id')->nullable();
                $table->string('note', 255)->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['account', 'account_id'], 'sled_account_idx');
                $table->index('booking_id', 'sled_booking_idx');
            });
        }

        if (! Schema::hasTable('service_commission_rules')) {
            Schema::create('service_commission_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('provider_id')->nullable();
                $table->unsignedBigInteger('service_id')->nullable();
                $table->decimal('percent', 5, 2)->default(0);
                $table->unsignedBigInteger('fixed_minor')->default(0);
                $table->boolean('is_active')->default(true);
                $table->string('note', 255)->nullable();
                $table->timestamps();
                $table->index(['provider_id', 'service_id'], 'scr_scope_idx');
            });
        }

        if (! Schema::hasTable('service_earnings')) {
            Schema::create('service_earnings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('booking_id');
                $table->unsignedBigInteger('provider_id');
                $table->string('kind', 12)->default('booking');        // booking | fee | adjustment (a refund after the earning was booked)
                $table->string('dedupe_key', 60)->unique();            // the same event can never create two rows
                $table->string('collected_as', 10);                    // online | cash
                $table->bigInteger('gross_minor');                     // what the customer paid for the job
                $table->bigInteger('commission_minor');
                $table->decimal('commission_percent', 5, 2)->default(0);
                $table->bigInteger('net_minor');                       // online: gross - commission. cash: -commission (the provider owes it)
                $table->string('status', 12)->default('pending');      // pending | available | in_payout | paid | reversed
                $table->timestamp('available_at')->nullable();
                $table->unsignedBigInteger('payout_id')->nullable();
                $table->timestamps();
                $table->index('booking_id', 'sear_booking_idx');
                $table->index(['provider_id', 'status'], 'sear_provider_status_idx');
                $table->index(['status', 'available_at'], 'sear_status_avail_idx');
            });
        }

        if (! Schema::hasTable('service_payouts')) {
            Schema::create('service_payouts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('provider_id');
                $table->bigInteger('amount_minor');
                $table->string('status', 12)->default('requested');    // requested | paid | failed | cancelled
                $table->string('requested_by', 12)->default('provider'); // provider | admin
                $table->json('bank_snapshot')->nullable();             // where the money went, as it was then (account number masked)
                $table->string('reference', 120)->nullable();          // bank / UTR reference entered by the admin
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('processed_by')->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();
                $table->index(['provider_id', 'status'], 'spo_provider_status_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['service_payouts', 'service_earnings', 'service_commission_rules', 'service_ledger_entries', 'service_refunds', 'service_payments'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
