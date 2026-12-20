<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            if (! Schema::hasColumn('banners', 'target_subcategory_ids')) {
                $table->json('target_subcategory_ids')->nullable()->after('banner_placement');
            }
        });
    }

    public function down(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            if (Schema::hasColumn('banners', 'target_subcategory_ids')) {
                $table->dropColumn('target_subcategory_ids');
            }
        });
    }
};
