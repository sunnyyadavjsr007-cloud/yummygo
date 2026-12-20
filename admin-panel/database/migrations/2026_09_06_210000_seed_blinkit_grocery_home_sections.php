<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // Deactivate old generic "Best Deals For You" to avoid duplication with new quick-commerce sections
        DB::table('home_sections')
            ->where('service_type', 'grocery')
            ->where('title', 'Best Deals For You')
            ->update(['is_active' => false]);

        $sections = [
            [
                'title' => 'Mega Deals & Daily Offers',
                'subtitle' => 'Special grocery discounts and bank cashbacks',
                'service_type' => 'grocery',
                'section_type' => 'banner_carousel',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'limit' => 6,
                    'layout_variant' => 'banner',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ]),
                'display_order' => 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'title' => '⚡ Delivered in 10 Minutes',
                'subtitle' => 'Fresh milk, bread, eggs & morning essentials',
                'service_type' => 'grocery',
                'section_type' => 'popular_dishes',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'limit' => 12,
                    'content_target' => 'products',
                    'layout_variant' => 'product_rail',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ]),
                'display_order' => 2,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'title' => 'Lowest Prices of the Day',
                'subtitle' => 'Save big on everyday essentials and snacks',
                'service_type' => 'grocery',
                'section_type' => 'recommended_for_you',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'limit' => 12,
                    'content_target' => 'products',
                    'layout_variant' => 'product_rail',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ]),
                'display_order' => 3,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'title' => 'Trending in Your Area',
                'subtitle' => 'Most loved grocery items near you',
                'service_type' => 'grocery',
                'section_type' => 'trending_near_you',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'limit' => 12,
                    'content_target' => 'products',
                    'layout_variant' => 'product_rail',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ]),
                'display_order' => 4,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'title' => 'Top Brands in Spotlight',
                'subtitle' => 'Shop your favourite grocery brands',
                'service_type' => 'grocery',
                'section_type' => 'shop_by_brand',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'limit' => 12,
                    'layout_variant' => 'category_grid',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ]),
                'display_order' => 5,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'title' => 'Coupons & Payment Offers',
                'subtitle' => 'Extra discounts on UPI, credit cards & wallet payments',
                'service_type' => 'grocery',
                'section_type' => 'admin_offers',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'limit' => 6,
                    'layout_variant' => 'scroller',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ]),
                'display_order' => 6,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'title' => 'Express Dark Stores Near You',
                'subtitle' => 'Nearest fulfillment centers delivering in 10-15 mins',
                'service_type' => 'grocery',
                'section_type' => 'nearby_restaurants',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'limit' => 8,
                    'layout_variant' => 'store_rail',
                    'restaurant_scope' => 'open_now',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ]),
                'display_order' => 7,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        foreach ($sections as $section) {
            $exists = DB::table('home_sections')
                ->where('service_type', 'grocery')
                ->where('title', $section['title'])
                ->exists();

            if (! $exists) {
                DB::table('home_sections')->insert($section);
            }
        }
    }

    public function down(): void
    {
        DB::table('home_sections')
            ->where('service_type', 'grocery')
            ->whereIn('title', [
                'Mega Deals & Daily Offers',
                '⚡ Delivered in 10 Minutes',
                'Lowest Prices of the Day',
                'Trending in Your Area',
                'Top Brands in Spotlight',
                'Coupons & Payment Offers',
                'Express Dark Stores Near You',
            ])
            ->delete();
    }
};

