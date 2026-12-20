<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('home_promos')) {
            return;
        }

        Schema::create('home_promos', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('service_type')->index();
            $table->string('promo_image')->nullable();
            $table->json('category_ids')->nullable();
            $table->json('menu_item_ids')->nullable();
            $table->unsignedInteger('display_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_promos');
    }
};