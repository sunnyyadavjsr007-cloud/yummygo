<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            if (! Schema::hasColumn('menu_items', 'custom_fields')) {
                $table->json('custom_fields')->nullable()->after('replacement_policy');
            }

            if (! Schema::hasColumn('menu_items', 'color_variants')) {
                $table->json('color_variants')->nullable()->after('custom_fields');
            }
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            foreach (['color_variants', 'custom_fields'] as $column) {
                if (Schema::hasColumn('menu_items', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
