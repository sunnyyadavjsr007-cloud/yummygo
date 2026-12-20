<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('brands')) {
            Schema::create('brands', function (Blueprint $table) {
                $table->id();
                $table->string('service_type')->default('grocery')->index();
                $table->string('name');
                $table->string('slug')->nullable();
                $table->text('description')->nullable();
                $table->string('image')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('display_order')->default(0);
                $table->timestamps();
                $table->unique(['service_type', 'slug']);
            });
        }

        if (Schema::hasTable('menu_items') && ! Schema::hasColumn('menu_items', 'brand_id')) {
            Schema::table('menu_items', function (Blueprint $table) {
                $table->foreignId('brand_id')->nullable()->after('cuisine_id')->constrained('brands')->nullOnDelete();
            });
        }

        if (Schema::hasTable('master_menu_items') && ! Schema::hasColumn('master_menu_items', 'brand_id')) {
            Schema::table('master_menu_items', function (Blueprint $table) {
                $table->foreignId('brand_id')->nullable()->after('cuisine_id')->constrained('brands')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('master_menu_items') && Schema::hasColumn('master_menu_items', 'brand_id')) {
            Schema::table('master_menu_items', function (Blueprint $table) {
                $table->dropConstrainedForeignId('brand_id');
            });
        }

        if (Schema::hasTable('menu_items') && Schema::hasColumn('menu_items', 'brand_id')) {
            Schema::table('menu_items', function (Blueprint $table) {
                $table->dropConstrainedForeignId('brand_id');
            });
        }

        Schema::dropIfExists('brands');
    }
};
