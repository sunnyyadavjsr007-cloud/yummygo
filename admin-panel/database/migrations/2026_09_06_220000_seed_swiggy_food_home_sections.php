<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the default FOOD home layout (section rows only). Every section pulls
 * real catalogue data at runtime (`data_source = auto`) - no demo restaurants,
 * menu items, images or coupons are created here.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $foodSections = [
            [
                'title' => 'Offers & Festivals',
                'subtitle' => 'Discounts from popular kitchens near you',
                'service_type' => 'food',
                'section_type' => 'banner_carousel',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'limit' => 6,
                    'layout_variant' => 'banner',
                    'background_color' => '#02060C',
                    'background_opacity' => 0.95,
                ]),
                'display_order' => 1,
                'is_active' => true,
            ],
            [
                'title' => "What's on your mind?",
                'subtitle' => 'Explore cuisines & curated categories',
                'service_type' => 'food',
                'section_type' => 'cuisine_grid',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'limit' => 10,
                    'layout_variant' => 'category_grid',
                    'popular_only' => true,
                    'background_color' => '#02060C',
                    'background_opacity' => 0.95,
                ]),
                'display_order' => 2,
                'is_active' => true,
            ],
            [
                'title' => 'Top Picks & Bestselling Dishes',
                'subtitle' => 'Most ordered delicacies in your neighbourhood',
                'service_type' => 'food',
                'section_type' => 'popular_dishes',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'limit' => 12,
                    'content_target' => 'products',
                    'layout_variant' => 'product_rail',
                    'background_color' => '#02060C',
                    'background_opacity' => 0.95,
                ]),
                'display_order' => 3,
                'is_active' => true,
            ],
            [
                'title' => 'Trending Food Near You',
                'subtitle' => 'Fastest delivering and highly rated meals',
                'service_type' => 'food',
                'section_type' => 'trending_near_you',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'limit' => 10,
                    'content_target' => 'products',
                    'layout_variant' => 'product_rail',
                    'background_color' => '#02060C',
                    'background_opacity' => 0.95,
                ]),
                'display_order' => 4,
                'is_active' => true,
            ],
            [
                'title' => 'Deals & Bank Offers',
                'subtitle' => 'Coupons, cashback and payment offers',
                'service_type' => 'food',
                'section_type' => 'admin_offers',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'limit' => 6,
                    'layout_variant' => 'hero',
                    'background_color' => '#02060C',
                    'background_opacity' => 0.95,
                ]),
                'display_order' => 5,
                'is_active' => true,
            ],
            [
                'title' => 'Restaurants Near You',
                'subtitle' => 'Discover the best kitchens in your area',
                'service_type' => 'food',
                'section_type' => 'restaurant_grid',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'limit' => 12,
                    'content_target' => 'stores',
                    'restaurant_scope' => 'featured',
                    'layout_variant' => 'grid',
                    'background_color' => '#02060C',
                    'background_opacity' => 0.95,
                ]),
                'display_order' => 6,
                'is_active' => true,
            ],
        ];

        foreach ($foodSections as $fs) {
            $exists = DB::table('home_sections')
                ->where('service_type', 'food')
                ->where('title', $fs['title'])
                ->first();

            if (! $exists) {
                DB::table('home_sections')->insert(array_merge($fs, [
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            } else {
                DB::table('home_sections')->where('id', $exists->id)->update(array_merge($fs, [
                    'updated_at' => $now,
                ]));
            }
        }
    }

    public function down(): void
    {
        DB::table('home_sections')->where('service_type', 'food')->delete();
    }
};
