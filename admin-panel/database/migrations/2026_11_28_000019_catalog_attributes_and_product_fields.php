<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catalog: attributes and attribute sets (the questions a product of a given service answers, like Weight or Colour),
 * and the extra product fields the new product wizard saves.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_attributes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->index();
            $table->string('input_type', 20)->default('text'); // text, number, select, multiselect, color, yesno
            $table->json('options')->nullable();                // choices for select / multiselect / color
            $table->string('unit', 30)->nullable();             // kg, ml, cm ...
            $table->string('service_type', 60)->nullable();     // null = every service
            $table->boolean('is_required')->default(false);
            $table->boolean('is_filterable')->default(false);   // shown as a filter in the app and web
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['service_type', 'is_active']);
        });

        Schema::create('attribute_sets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('service_type', 60)->nullable();
            $table->json('attribute_ids')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('menu_items', function (Blueprint $table) {
            foreach ([
                'slug' => fn () => $table->string('slug', 190)->nullable()->index(),
                'barcode' => fn () => $table->string('barcode', 64)->nullable(),
                'unit' => fn () => $table->string('unit', 40)->nullable(),
                'seo_title' => fn () => $table->string('seo_title', 190)->nullable(),
                'seo_description' => fn () => $table->string('seo_description', 400)->nullable(),
                'attribute_set_id' => fn () => $table->unsignedBigInteger('attribute_set_id')->nullable(),
            ] as $column => $add) {
                if (! Schema::hasColumn('menu_items', $column)) {
                    $add();
                }
            }
        });

        if (! Schema::hasColumn('reviews', 'menu_item_id')) {
            Schema::table('reviews', function (Blueprint $table) {
                $table->unsignedBigInteger('menu_item_id')->nullable()->after('restaurant_id')->index();
            });
        }
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            if (Schema::hasColumn('reviews', 'menu_item_id')) {
                $table->dropColumn('menu_item_id');
            }
        });
        Schema::table('menu_items', function (Blueprint $table) {
            foreach (['slug', 'barcode', 'unit', 'seo_title', 'seo_description', 'attribute_set_id'] as $c) {
                if (Schema::hasColumn('menu_items', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
        Schema::dropIfExists('attribute_sets');
        Schema::dropIfExists('product_attributes');
    }
};
