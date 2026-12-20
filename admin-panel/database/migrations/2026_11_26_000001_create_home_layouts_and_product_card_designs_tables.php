<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_card_designs')) {
            Schema::create('product_card_designs', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('slug', 140)->unique();
                $table->string('layout_mode', 20)->default('auto');
                $table->boolean('is_default')->default(false);
                $table->json('config')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('home_builder_layouts')) {
            Schema::create('home_builder_layouts', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('service_slug', 60)->index();
                $table->string('home_type', 30)->default('normal');
                $table->string('status', 20)->default('draft');
                $table->boolean('is_active')->default(true);
                $table->json('draft_json')->nullable();
                $table->json('published_json')->nullable();
                $table->json('tabs_draft')->nullable();
                $table->json('tabs_published')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('home_builder_layouts');
        Schema::dropIfExists('product_card_designs');
    }
};
