<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('global_menu_categories', function (Blueprint $table) {
            if (! Schema::hasColumn('global_menu_categories', 'card_background_color')) {
                $table->string('card_background_color', 24)->nullable()->after('image');
            }

            if (! Schema::hasColumn('global_menu_categories', 'card_background_image')) {
                $table->string('card_background_image')->nullable()->after('card_background_color');
            }
        });
    }

    public function down(): void
    {
        Schema::table('global_menu_categories', function (Blueprint $table) {
            if (Schema::hasColumn('global_menu_categories', 'card_background_image')) {
                $table->dropColumn('card_background_image');
            }

            if (Schema::hasColumn('global_menu_categories', 'card_background_color')) {
                $table->dropColumn('card_background_color');
            }
        });
    }
};