<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('home_sections')->where('service_type', 'grocery')->exists()) {
            return;
        }

        $now = now();
        DB::table('home_sections')->insert([
            [
                'title' => 'Shop by Category',
                'subtitle' => 'Browse approved grocery categories',
                'service_type' => 'grocery',
                'section_type' => 'cuisine_grid',
                'data_source' => 'auto',
                'configuration' => json_encode(['limit' => 8, 'background_color' => '#FFFFFF', 'background_opacity' => 0.88]),
                'display_order' => 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'title' => 'Best Deals For You',
                'subtitle' => 'Approved grocery products available near you',
                'service_type' => 'grocery',
                'section_type' => 'popular_dishes',
                'data_source' => 'auto',
                'configuration' => json_encode(['limit' => 12, 'background_color' => '#FFFFFF', 'background_opacity' => 0.88]),
                'display_order' => 2,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'title' => 'Popular Stores Near You',
                'subtitle' => 'Verified grocery stores serving your location',
                'service_type' => 'grocery',
                'section_type' => 'restaurant_grid',
                'data_source' => 'auto',
                'configuration' => json_encode(['limit' => 8, 'restaurant_scope' => 'top_rated', 'background_color' => '#FFFFFF', 'background_opacity' => 0.88]),
                'display_order' => 3,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        DB::table('home_sections')
            ->where('service_type', 'grocery')
            ->whereIn('title', ['Shop by Category', 'Best Deals For You', 'Popular Stores Near You'])
            ->delete();
    }
};
