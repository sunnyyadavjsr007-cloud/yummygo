<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // Update existing display orders to space out for new feature sections
        DB::table('home_sections')
            ->where('service_type', 'grocery')
            ->where('section_type', 'popular_dishes')
            ->where('title', '⚡ Delivered in 10 Minutes')
            ->update(['display_order' => 3]);

        DB::table('home_sections')
            ->where('service_type', 'grocery')
            ->where('section_type', 'recommended_for_you')
            ->update(['display_order' => 7]);

        DB::table('home_sections')
            ->where('service_type', 'grocery')
            ->where('section_type', 'trending_near_you')
            ->update(['display_order' => 8]);

        DB::table('home_sections')
            ->where('service_type', 'grocery')
            ->where('section_type', 'shop_by_brand')
            ->update(['display_order' => 9]);

        DB::table('home_sections')
            ->where('service_type', 'grocery')
            ->where('section_type', 'admin_offers')
            ->update(['display_order' => 10]);

        DB::table('home_sections')
            ->where('service_type', 'grocery')
            ->where('section_type', 'nearby_restaurants')
            ->update(['display_order' => 11]);

        $sections = [
            [
                // Seeded inactive: the store owner maps real catalog products
                // (Home Section > MaxxSaver builder) before enabling it.
                'title' => 'MaxxSaver Wholesale Deals',
                'subtitle' => 'Unlock wholesale deal prices on your everyday basket',
                'service_type' => 'grocery',
                'section_type' => 'max_saver',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'min_spend' => 499,
                    'badge_text' => 'MAX SAVER',
                    'condition_text' => 'on orders above ₹499',
                    'button_text' => 'Explore',
                    'gradient_start' => '#4A154B',
                    'gradient_end' => '#1E0926',
                    'ticker_bg_color' => '#18071F',
                    'menu_item_ids' => [],
                    'deal_prices' => [],
                    'layout_variant' => 'hero_banner',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ]),
                'display_order' => 2,
                'is_active' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                // Seeded inactive: set the pass price/duration and pick the
                // covered products before enabling it.
                'title' => 'Hyperdash Saver Pass',
                'subtitle' => 'Daily grocery essentials at guaranteed lower prices',
                'service_type' => 'grocery',
                'section_type' => 'saver_pass',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'pass_title' => 'Hyperdash Saver Pass',
                    'pass_tagline' => 'Lock lower prices on your daily essentials',
                    'pass_price' => '₹49 for 30 days',
                    'price_amount' => 49,
                    'duration_days' => 30,
                    'pass_discount_percent' => 8,
                    'button_text' => 'Activate Pass',
                    'menu_item_ids' => [],
                    'item_pass_prices' => [],
                    'layout_variant' => 'pass_card',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ]),
                'display_order' => 4,
                'is_active' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'title' => 'Order Again',
                'subtitle' => 'Your frequently ordered groceries & essentials',
                'service_type' => 'grocery',
                'section_type' => 'order_again',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'limit' => 6,
                    'layout_variant' => 'order_again_grid',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ]),
                'display_order' => 5,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'title' => 'Why Shop With Us',
                'subtitle' => 'Guaranteed quality & express 10-minute delivery',
                'service_type' => 'grocery',
                'section_type' => 'benefits_strip',
                'data_source' => 'auto',
                'configuration' => json_encode([
                    'benefits' => [
                        ['icon' => 'bolt_rounded', 'title' => '10-minute delivery', 'subtitle' => 'Free delivery on ₹149+'],
                        ['icon' => 'verified_rounded', 'title' => 'Best Quality Guarantee', 'subtitle' => 'Fresh or refund'],
                        ['icon' => 'local_offer_rounded', 'title' => 'Unbeatable Prices', 'subtitle' => 'Direct from source'],
                    ],
                    'layout_variant' => 'benefits_strip',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ]),
                'display_order' => 6,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        foreach ($sections as $section) {
            $exists = DB::table('home_sections')
                ->where('service_type', 'grocery')
                ->where('section_type', $section['section_type'])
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
            ->whereIn('section_type', [
                'max_saver',
                'saver_pass',
                'order_again',
                'benefits_strip',
            ])
            ->delete();
    }
};

