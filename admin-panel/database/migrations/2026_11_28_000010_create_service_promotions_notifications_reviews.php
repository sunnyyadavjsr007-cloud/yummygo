<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 7: coupons, notifications and reviews.
 *  - coupons / redemptions: discount codes for service bookings, with who pays for the discount (platform or provider).
 *  - notifications: what each person is told, kept in the app whether or not a push reached their phone.
 *  - reviews: one rating per completed booking, published unless an admin hides it.
 * Columns added to existing tables have no foreign keys (SQLite rebuilds tables and would cascade) and short index names
 * (MariaDB allows 64 characters).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('service_coupons')) {
            Schema::create('service_coupons', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40)->unique();                 // stored in capitals
                $table->string('title', 120);
                $table->string('description', 255)->nullable();
                $table->string('discount_type', 10);                  // percent | flat
                $table->decimal('value', 10, 2);                      // percent (0-100) or flat amount
                $table->unsignedBigInteger('max_discount_minor')->nullable();
                $table->unsignedBigInteger('min_order_minor')->default(0);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->unsignedInteger('usage_limit')->nullable();   // total uses allowed
                $table->unsignedSmallInteger('per_user_limit')->default(1);
                $table->boolean('first_booking_only')->default(false);
                $table->string('funded_by', 10)->default('platform'); // platform | provider
                $table->json('service_ids')->nullable();              // limited to these services (null = all)
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('service_coupon_redemptions')) {
            Schema::create('service_coupon_redemptions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('coupon_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('booking_id');
                $table->unsignedBigInteger('discount_minor');
                $table->string('status', 10)->default('reserved');    // reserved (counts as used) | released (booking never happened)
                $table->timestamps();
                $table->unique('booking_id', 'scr_booking_uq');
                $table->index(['coupon_id', 'status'], 'scr_coupon_status_idx');
                $table->index(['coupon_id', 'user_id', 'status'], 'scr_coupon_user_idx');
            });
        }

        if (! Schema::hasTable('service_notifications')) {
            Schema::create('service_notifications', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('type', 60);
                $table->string('title', 160);
                $table->string('body', 500)->nullable();
                $table->json('data')->nullable();
                $table->unsignedBigInteger('booking_id')->nullable();
                $table->string('dedupe_key', 120)->nullable();        // the same event never tells the same person twice
                $table->timestamp('read_at')->nullable();
                $table->timestamp('pushed_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'read_at'], 'snot_user_read_idx');
                $table->unique('dedupe_key', 'snot_dedupe_uq');
            });
        }

        if (! Schema::hasTable('service_reviews')) {
            Schema::create('service_reviews', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('booking_id')->unique();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('provider_id');
                $table->unsignedBigInteger('technician_id')->nullable();
                $table->unsignedBigInteger('service_id');
                $table->unsignedTinyInteger('rating');                // 1 to 5
                $table->unsignedTinyInteger('technician_rating')->nullable();
                $table->text('comment')->nullable();
                $table->string('status', 10)->default('published');   // published | hidden
                $table->text('provider_reply')->nullable();
                $table->timestamp('replied_at')->nullable();
                $table->unsignedBigInteger('moderated_by')->nullable();
                $table->string('moderation_note', 255)->nullable();
                $table->timestamps();
                $table->index(['provider_id', 'status'], 'srev_provider_status_idx');
                $table->index(['service_id', 'status'], 'srev_service_status_idx');
            });
        }

        if (Schema::hasTable('service_providers') && ! Schema::hasColumn('service_providers', 'rating_avg')) {
            Schema::table('service_providers', function (Blueprint $table) {
                $table->decimal('rating_avg', 3, 2)->nullable();
                $table->unsignedInteger('rating_count')->default(0);
            });
        }
        if (Schema::hasTable('service_catalog_items') && ! Schema::hasColumn('service_catalog_items', 'reviews_count')) {
            Schema::table('service_catalog_items', function (Blueprint $table) {
                $table->unsignedInteger('reviews_count')->default(0);
            });
        }
    }

    public function down(): void
    {
        foreach (['service_reviews', 'service_notifications', 'service_coupon_redemptions', 'service_coupons'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasColumn('service_providers', 'rating_avg')) {
            Schema::table('service_providers', fn (Blueprint $t) => $t->dropColumn(['rating_avg', 'rating_count']));
        }
        if (Schema::hasColumn('service_catalog_items', 'reviews_count')) {
            Schema::table('service_catalog_items', fn (Blueprint $t) => $t->dropColumn('reviews_count'));
        }
    }
};
