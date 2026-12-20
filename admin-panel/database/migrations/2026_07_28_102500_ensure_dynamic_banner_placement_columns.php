<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            if (! Schema::hasColumn('banners', 'banner_placement')) {
                $table->string('banner_placement', 40)
                    ->default('home_top')
                    ->after('display_platform')
                    ->index();
            }

            if (! Schema::hasColumn('banners', 'target_subcategory_ids')) {
                $table->json('target_subcategory_ids')->nullable()->after('banner_placement');
            }

            if (! Schema::hasColumn('banners', 'target_section_keys')) {
                $table->json('target_section_keys')->nullable()->after('target_subcategory_ids');
            }
        });
    }

    public function down(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            if (Schema::hasColumn('banners', 'target_section_keys')) {
                $table->dropColumn('target_section_keys');
            }

            if (Schema::hasColumn('banners', 'target_subcategory_ids')) {
                $table->dropColumn('target_subcategory_ids');
            }

            if (Schema::hasColumn('banners', 'banner_placement')) {
                $table->dropIndex(['banner_placement']);
                $table->dropColumn('banner_placement');
            }
        });
    }
};