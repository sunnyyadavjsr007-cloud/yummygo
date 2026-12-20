<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('global_menu_categories', function (Blueprint $table) {
            if (! Schema::hasColumn('global_menu_categories', 'card_text_color')) {
                $table->string('card_text_color', 24)->nullable()->after('card_background_image');
            }
        });
    }

    public function down(): void
    {
        Schema::table('global_menu_categories', function (Blueprint $table) {
            if (Schema::hasColumn('global_menu_categories', 'card_text_color')) {
                $table->dropColumn('card_text_color');
            }
        });
    }
};