<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_order_drafts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('assistant_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('restaurant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 32)->default('active')->index();
            $table->string('commerce_state', 48)->default('idle')->index();
            $table->string('intent', 48)->nullable();
            $table->string('order_type', 24)->nullable();
            $table->foreignId('address_id')->nullable()->constrained('addresses')->nullOnDelete();
            $table->string('payment_method', 32)->default('cod');
            $table->string('coupon_code', 80)->nullable();
            $table->json('items')->nullable();
            $table->json('slots')->nullable();
            $table->json('cards')->nullable();
            $table->json('quote')->nullable();
            $table->timestamp('quote_expires_at')->nullable();
            $table->boolean('requires_confirmation')->default(false);
            $table->timestamp('confirmed_at')->nullable();
            $table->string('idempotency_key', 120)->nullable();
            $table->timestamps();

            $table->index(['assistant_session_id', 'status']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_order_drafts');
    }
};
