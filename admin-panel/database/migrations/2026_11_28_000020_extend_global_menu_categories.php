<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Category page extras the app and web show: small icon, wide banner, header colours, search phrases, featured flag, SEO. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('global_menu_categories', function (Blueprint $table) {
            foreach ([
                'icon' => fn () => $table->string('icon', 255)->nullable(),
                'banner' => fn () => $table->string('banner', 255)->nullable(),
                'is_featured' => fn () => $table->boolean('is_featured')->default(false),
                'seo_title' => fn () => $table->string('seo_title', 190)->nullable(),
                'seo_description' => fn () => $table->string('seo_description', 400)->nullable(),
                'default_attribute_set_id' => fn () => $table->unsignedBigInteger('default_attribute_set_id')->nullable(),
                'header_bg_color' => fn () => $table->string('header_bg_color', 12)->nullable(),
                'header_font_color' => fn () => $table->string('header_font_color', 12)->nullable(),
                'search_hints' => fn () => $table->json('search_hints')->nullable(),
            ] as $column => $add) {
                if (! Schema::hasColumn('global_menu_categories', $column)) {
                    $add();
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('global_menu_categories', function (Blueprint $table) {
            foreach (['icon', 'banner', 'is_featured', 'seo_title', 'seo_description', 'default_attribute_set_id', 'header_bg_color', 'header_font_color', 'search_hints'] as $c) {
                if (Schema::hasColumn('global_menu_categories', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
