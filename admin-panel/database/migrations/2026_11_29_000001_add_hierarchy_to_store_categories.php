<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A store keeps its own categories and subcategories. Each one is filed under an admin category (global_category_id and
 * global_subcategory_id, already there) and, for a restaurant, mapped to a cuisine.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            if (! Schema::hasColumn('categories', 'parent_id')) {
                $table->unsignedBigInteger('parent_id')->nullable()->after('restaurant_id')->index();
            }
            if (! Schema::hasColumn('categories', 'cuisine_id')) {
                $table->unsignedBigInteger('cuisine_id')->nullable()->after('global_subcategory_id')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            foreach (['parent_id', 'cuisine_id'] as $column) {
                if (Schema::hasColumn('categories', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
