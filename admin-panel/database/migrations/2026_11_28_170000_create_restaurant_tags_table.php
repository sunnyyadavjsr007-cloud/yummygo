<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('restaurant_tags')) {
            Schema::create('restaurant_tags', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('image');
                $table->boolean('is_active')->default(true);
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('restaurants') && ! Schema::hasColumn('restaurants', 'restaurant_tag_id')) {
            Schema::table('restaurants', function (Blueprint $table) {
                $table->foreignId('restaurant_tag_id')
                    ->nullable()
                    ->after('is_verified')
                    ->constrained('restaurant_tags')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('restaurants') && Schema::hasColumn('restaurants', 'restaurant_tag_id')) {
            Schema::table('restaurants', function (Blueprint $table) {
                $table->dropConstrainedForeignId('restaurant_tag_id');
            });
        }
        Schema::dropIfExists('restaurant_tags');
    }
};
