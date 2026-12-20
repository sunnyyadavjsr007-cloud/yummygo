<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('global_menu_categories', function (Blueprint $table) {
            $table->string('service_type', 32)->default('food')->after('parent_id')->index();
            $table->decimal('tax_rate', 5, 2)->nullable()->after('description');
            $table->decimal('commission_rate', 5, 2)->nullable()->after('tax_rate');
        });
        Schema::table('master_menu_items', function (Blueprint $table) {
            $table->string('service_type', 32)->default('food')->after('id')->index();
            $table->unsignedBigInteger('global_category_id')->nullable()->after('service_type')->index();
            $table->unsignedBigInteger('global_subcategory_id')->nullable()->after('global_category_id')->index();
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->unsignedBigInteger('global_category_id')->nullable()->after('restaurant_id')->index();
            $table->decimal('tax_rate', 5, 2)->nullable()->after('image');
            $table->decimal('commission_rate', 5, 2)->nullable()->after('tax_rate');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex(['global_category_id']);
            $table->dropColumn('global_category_id');
            $table->dropColumn(['tax_rate', 'commission_rate']);
        });
        Schema::table('master_menu_items', function (Blueprint $table) {
            $table->dropIndex(['global_subcategory_id']);
            $table->dropIndex(['global_category_id']);
            $table->dropColumn(['global_subcategory_id', 'global_category_id']);
            $table->dropColumn('service_type');
        });
        Schema::table('global_menu_categories', function (Blueprint $table) {
            $table->dropColumn(['service_type', 'tax_rate', 'commission_rate']);
        });
    }
};
