<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('menu_items')) {
            return;
        }

        Schema::table('menu_items', function (Blueprint $table) {
            if (! Schema::hasColumn('menu_items', 'track_inventory')) {
                $table->boolean('track_inventory')->default(false)->after('is_available');
            }

            if (! Schema::hasColumn('menu_items', 'stock_quantity')) {
                $table->unsignedInteger('stock_quantity')->nullable()->after('track_inventory');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('menu_items')) {
            return;
        }

        Schema::table('menu_items', function (Blueprint $table) {
            if (Schema::hasColumn('menu_items', 'stock_quantity')) {
                $table->dropColumn('stock_quantity');
            }

            if (Schema::hasColumn('menu_items', 'track_inventory')) {
                $table->dropColumn('track_inventory');
            }
        });
    }
};
