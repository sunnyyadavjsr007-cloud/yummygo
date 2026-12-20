<?php

namespace Database\Seeders;

use App\Models\HomeSection;
use App\Models\MenuItem;
use Illuminate\Database\Seeder;

/**
 * Wires the MaxxSaver, Saver Pass, Order Again and Benefits home sections to
 * REAL catalogue products for a service and activates them.
 *
 *   php artisan db:seed --class=GroceryFeatureSectionsSeeder
 *
 * Idempotent - safe to re-run. If the service has no catalogue products, the
 * MaxxSaver / Saver Pass sections are created but left inactive.
 */
class GroceryFeatureSectionsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['grocery'] as $serviceType) {
            $this->seedForService($serviceType);
        }
    }

    private function seedForService(string $serviceType): void
    {
        // Prefer real products that actually have a discount, spread across
        // categories, then top up with anything else available.
        $products = MenuItem::query()
            ->whereHas('restaurant', fn ($q) => $q->where('service_type', $serviceType)->where('is_verified', true))
            ->where('is_available', true)
            ->where(function ($q) {
                $q->where('track_inventory', false)->orWhereNull('track_inventory')->orWhere('stock_quantity', '>', 0);
            })
            ->where(function ($q) {
                $q->whereNull('approval_status')->orWhere('approval_status', 'approved');
            })
            ->orderByRaw('CASE WHEN discounted_price IS NOT NULL AND discounted_price > 0 AND discounted_price < price THEN 0 ELSE 1 END')
            ->orderByDesc('is_recommended')
            ->orderBy('id')
            ->get(['id', 'category_id', 'name']);

        // De-dupe by category so the cards show variety, then fill up.
        $spread = $products->unique('category_id')->values();
        $filled = $spread->concat($products->whereNotIn('id', $spread->pluck('id')))->values();

        $maxSaverIds = $filled->take(6)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $saverPassIds = $filled->take(5)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $hasProducts = ! empty($maxSaverIds);
        if (! $hasProducts) {
            $this->command?->warn("[$serviceType] no catalogue products found - MaxxSaver / Saver Pass left inactive.");
        }

        // ---- MaxxSaver hero banner --------------------------------------------
        HomeSection::updateOrCreate(
            ['service_type' => $serviceType, 'section_type' => 'max_saver'],
            [
                'title' => 'MaxxSaver Wholesale Deals',
                'subtitle' => 'Unlock wholesale deal prices on your everyday basket',
                'data_source' => 'auto',
                'display_order' => 2,
                'is_active' => $hasProducts,
                'configuration' => [
                    'min_spend' => 499,
                    'badge_text' => 'MAX SAVER',
                    'condition_text' => 'on orders above ₹499',
                    'button_text' => 'Explore',
                    'gradient_start' => '#4A154B',
                    'gradient_end' => '#1E0926',
                    'ticker_bg_color' => '#18071F',
                    'product_ids' => $maxSaverIds,
                    'menu_item_ids' => [],
                    'deal_prices' => [],
                    'layout_variant' => 'hero_banner',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ],
            ]
        );

        // ---- Saver Pass card -------------------------------------------------
        HomeSection::updateOrCreate(
            ['service_type' => $serviceType, 'section_type' => 'saver_pass'],
            [
                'title' => 'Hyperdash Saver Pass',
                'subtitle' => 'Daily grocery essentials at guaranteed lower prices',
                'data_source' => 'auto',
                'display_order' => 4,
                'is_active' => $hasProducts,
                'configuration' => [
                    'pass_title' => 'Hyperdash Saver Pass',
                    'pass_tagline' => 'Lock lower prices on your daily essentials',
                    'pass_price' => '₹49 for 30 days',
                    'price_amount' => 49,
                    'duration_days' => 30,
                    'pass_discount_percent' => 8,
                    'button_text' => 'Activate Pass',
                    'product_ids' => $saverPassIds,
                    'menu_item_ids' => [],
                    'item_pass_prices' => [],
                    'layout_variant' => 'pass_card',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ],
            ]
        );

        // ---- Order Again (real order history, always safe) ------------------
        HomeSection::updateOrCreate(
            ['service_type' => $serviceType, 'section_type' => 'order_again'],
            [
                'title' => 'Order Again',
                'subtitle' => 'Your frequently ordered groceries & essentials',
                'data_source' => 'auto',
                'display_order' => 5,
                'is_active' => true,
                'configuration' => [
                    'limit' => 6,
                    'layout_variant' => 'order_again_grid',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ],
            ]
        );

        // ---- Benefits strip (marketing copy) ------------------------------
        HomeSection::updateOrCreate(
            ['service_type' => $serviceType, 'section_type' => 'benefits_strip'],
            [
                'title' => 'Why Shop With Us',
                'subtitle' => 'Guaranteed quality & express delivery',
                'data_source' => 'auto',
                'display_order' => 6,
                'is_active' => true,
                'configuration' => [
                    'benefits' => [
                        ['icon' => 'bolt_rounded', 'title' => 'Fast delivery', 'subtitle' => 'Groceries at your door in minutes'],
                        ['icon' => 'verified_rounded', 'title' => 'Quality guarantee', 'subtitle' => 'Fresh or full refund'],
                        ['icon' => 'local_offer_rounded', 'title' => 'Everyday low prices', 'subtitle' => 'Direct from the source'],
                    ],
                    'layout_variant' => 'benefits_strip',
                    'background_color' => '#FFFFFF',
                    'background_opacity' => 0.88,
                ],
            ]
        );

        $this->command?->info(sprintf(
            '[%s] MaxxSaver=%d products, SaverPass=%d products, active=%s',
            $serviceType,
            count($maxSaverIds),
            count($saverPassIds),
            $hasProducts ? 'yes' : 'no'
        ));
    }
}
