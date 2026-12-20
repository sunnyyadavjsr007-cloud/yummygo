<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('categories', 'global_subcategory_id')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->unsignedBigInteger('global_subcategory_id')->nullable()->after('global_category_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('categories', 'global_subcategory_id')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->dropIndex(['global_subcategory_id']);
                $table->dropColumn('global_subcategory_id');
            });
        }
    }
};
