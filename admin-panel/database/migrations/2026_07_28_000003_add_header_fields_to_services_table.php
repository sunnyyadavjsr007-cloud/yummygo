<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            if (! Schema::hasColumn('services', 'header_label')) {
                $table->string('header_label', 80)->nullable()->after('name');
            }
            if (! Schema::hasColumn('services', 'header_icon')) {
                $table->string('header_icon')->nullable()->after('header_label');
            }
            if (! Schema::hasColumn('services', 'header_color')) {
                $table->string('header_color', 24)->nullable()->after('header_icon');
            }
            if (! Schema::hasColumn('services', 'header_visible')) {
                $table->boolean('header_visible')->default(false)->after('header_color')->index();
            }
        });

        $now = now();
        $defaults = [
            ['name' => 'Food Delivery', 'slug' => 'food', 'header_label' => 'Food', 'header_color' => '#F97316', 'header_visible' => false, 'is_active' => true, 'sort_order' => 1],
            ['name' => 'Grocery', 'slug' => 'grocery', 'header_label' => 'Grocery', 'header_color' => '#0D7FDB', 'header_visible' => true, 'is_active' => true, 'sort_order' => 2],
            ['name' => 'Fashion', 'slug' => 'fashion', 'header_label' => 'Fashion', 'header_color' => '#E85D75', 'header_visible' => true, 'is_active' => true, 'sort_order' => 3],
            ['name' => 'Electronics', 'slug' => 'electronics', 'header_label' => 'Electronics', 'header_color' => '#2563EB', 'header_visible' => true, 'is_active' => true, 'sort_order' => 4],
            ['name' => 'Beauty', 'slug' => 'beauty', 'header_label' => 'Beauty', 'header_color' => '#D946EF', 'header_visible' => true, 'is_active' => true, 'sort_order' => 5],
            ['name' => 'Kids', 'slug' => 'kids', 'header_label' => 'Kids', 'header_color' => '#F59E0B', 'header_visible' => true, 'is_active' => true, 'sort_order' => 6],
        ];

        foreach ($defaults as $service) {
            DB::table('services')->updateOrInsert(
                ['slug' => $service['slug']],
                array_merge($service, ['updated_at' => $now, 'created_at' => $now])
            );
        }
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            if (Schema::hasColumn('services', 'header_visible')) {
                $table->dropColumn('header_visible');
            }
            if (Schema::hasColumn('services', 'header_color')) {
                $table->dropColumn('header_color');
            }
            if (Schema::hasColumn('services', 'header_icon')) {
                $table->dropColumn('header_icon');
            }
            if (Schema::hasColumn('services', 'header_label')) {
                $table->dropColumn('header_label');
            }
        });
    }
};