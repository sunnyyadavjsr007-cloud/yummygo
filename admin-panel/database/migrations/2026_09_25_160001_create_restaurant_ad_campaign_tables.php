<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_ad_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('status', 24)->default('draft');
            $table->decimal('max_cpc', 8, 2);
            $table->decimal('daily_budget', 10, 2)->nullable();
            $table->decimal('total_budget', 10, 2)->nullable();
            $table->decimal('spent_total', 10, 2)->default(0);
            $table->decimal('spent_today', 10, 2)->default(0);
            $table->date('starts_at');
            $table->date('ends_at')->nullable();
            $table->json('targeting')->nullable();
            $table->foreignId('admin_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('admin_reviewed_at')->nullable();
            $table->string('admin_review_note')->nullable();
            $table->string('rejected_reason')->nullable();
            $table->string('paused_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'restaurant_id']);
            $table->index(['status', 'starts_at', 'ends_at']);
        });

        Schema::create('ad_impressions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_ad_campaign_id')->constrained('restaurant_ad_campaigns')->cascadeOnDelete();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('session_id')->nullable();
            $table->string('surface', 32);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['restaurant_ad_campaign_id', 'created_at']);
            $table->index(['surface', 'created_at']);
        });

        Schema::create('ad_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_ad_campaign_id')->constrained('restaurant_ad_campaigns')->cascadeOnDelete();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('session_id')->nullable();
            $table->string('surface', 32);
            $table->decimal('price_paid', 8, 2)->default(0);
            $table->decimal('rank_at_serve', 10, 4)->nullable();
            $table->decimal('competitor_rank_used', 10, 4)->nullable();
            $table->foreignId('restaurant_ad_wallet_transaction_id')->nullable()
                ->constrained('restaurant_ad_wallet_transactions')->nullOnDelete();
            $table->boolean('is_billed')->default(false);
            $table->string('ip_address', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['restaurant_ad_campaign_id', 'user_id', 'created_at']);
            $table->index(['restaurant_ad_campaign_id', 'is_billed']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_clicks');
        Schema::dropIfExists('ad_impressions');
        Schema::dropIfExists('restaurant_ad_campaigns');
    }
};
