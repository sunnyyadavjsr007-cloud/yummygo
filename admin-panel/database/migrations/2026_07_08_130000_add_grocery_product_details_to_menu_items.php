<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('menu_items')) {
            Schema::table('menu_items', function (Blueprint $table) {
                if (! Schema::hasColumn('menu_items', 'sku')) {
                    $table->string('sku')->nullable()->after('name')->index();
                }

                if (! Schema::hasColumn('menu_items', 'replacement_available')) {
                    $table->boolean('replacement_available')->default(false)->after('stock_quantity');
                }

                if (! Schema::hasColumn('menu_items', 'replacement_policy')) {
                    $table->text('replacement_policy')->nullable()->after('replacement_available');
                }
            });
        }

        if (! Schema::hasTable('user_favorite_menu_items')) {
            Schema::create('user_favorite_menu_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['user_id', 'menu_item_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_favorite_menu_items');

        if (Schema::hasTable('menu_items')) {
            Schema::table('menu_items', function (Blueprint $table) {
                foreach (['replacement_policy', 'replacement_available', 'sku'] as $column) {
                    if (Schema::hasColumn('menu_items', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
