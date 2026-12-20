<?php

namespace Database\Seeders;

use App\Models\HomeBuilderLayout;
use App\Models\ProductCardDesign;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Builds a distinct set of product-card designs and a complete Quick Commerce + Food home
 * (every section type), with each product section mapped to a different design.
 * Idempotent: designs are matched by slug; layouts are rebuilt as published.
 */
class HomeBuilderShowcaseSeeder extends Seeder
{
    private string $service = 'grocery';
    private string $accent = '#059669';

    public function run(): void
    {
        $p = ProductCardDesign::presets();
        $base = $p['hypercom_clean'];
        $v = fn (array $over, ?array $from = null) => array_replace_recursive($from ?? $base, $over);

        $defs = [
            'fresh-clean' => ['Fresh Clean (Quick default)', $base],
            'blinkit-green' => ['Compact Outline Green', $p['blinkit_green'] ?? $v(['button' => ['type' => 'outline']])],
            'toing-pink' => ['Toing Pink Floating', $p['toing_pink'] ?? $v(['button' => ['type' => 'floating_icon', 'bg' => '#D81B60']])],
            'dark-luxe' => ['Dark Luxe Full Button', $v(['typography' => ['title_color' => '#F8FAFC', 'price_color' => '#FBBF24', 'show_pack' => true]], $p['dark_luxe'] ?? $v(['container' => ['background' => '#0F172A']]))],
            'flash-amber' => ['Flash Deal Amber', $p['flash_amber'] ?? $v(['button' => ['bg' => '#F59E0B']])],
            'food-coral' => ['Food Coral Dish Card', $p['food_coral'] ?? $v(['button' => ['bg' => '#E54D32']])],
            'mint-soft' => ['Mint Soft Button', $v(['container' => ['radius' => 22, 'background' => '#F0FDF4', 'border_color' => '#BBF7D0'], 'button' => ['type' => 'soft', 'bg' => '#16A34A'], 'image' => ['aspect' => 'tall', 'badge_bg' => '#16A34A']])],
            'berry-retail' => ['Berry Retail Price', $v(['container' => ['radius' => 12, 'shadow' => 'md', 'border_color' => '#E9D5FF'], 'button' => ['type' => 'full', 'bg' => '#7C3AED', 'label' => 'ADD TO CART', 'height' => 34], 'typography' => ['price_layout' => 'retail', 'show_brand' => true], 'image' => ['container' => 'bleed', 'badge_style' => 'ribbon', 'badge_bg' => '#7C3AED', 'eta_bg' => '#F5F3FF', 'eta_color' => '#7C3AED']])],
            'spice-bold' => ['Spice Bold Dish', $v(['container' => ['radius' => 18, 'shadow' => 'glow', 'border_width' => 0], 'button' => ['type' => 'pill', 'bg' => '#B91C1C', 'label' => 'ORDER', 'radius' => 99], 'image' => ['aspect' => 'tall', 'badge_style' => 'pill', 'badge_bg' => '#B91C1C', 'eta_bg' => '#FEF2F2', 'eta_color' => '#B91C1C'], 'typography' => ['show_brand' => true, 'show_pack' => false]])],
            'sky-minimal' => ['Sky Minimal', $v(['container' => ['radius' => 8, 'shadow' => 'none', 'border_color' => '#BFDBFE', 'width' => '148'], 'button' => ['type' => 'outline', 'bg' => '#2563EB', 'text_color' => '#2563EB', 'border' => '#2563EB', 'radius' => 6], 'image' => ['aspect' => 'compact', 'badge_style' => 'subtle', 'badge_bg' => '#2563EB', 'eta_bg' => '#EFF6FF', 'eta_color' => '#2563EB']])],
        ];

        $id = [];
        foreach ($defs as $slug => [$name, $config]) {
            $d = ProductCardDesign::updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'layout_mode' => $config['layout_mode'] ?? 'auto', 'config' => $config, 'is_default' => $slug === 'fresh-clean']
            );
            $id[$slug] = $d->id;
        }
        ProductCardDesign::where('slug', '!=', 'fresh-clean')->where('is_default', true)->update(['is_default' => false]);

        $this->service = 'grocery';
        $this->accent = '#059669';
        [$tabs, $tabLayouts] = $this->categoryTabs($id);
        $this->layout('grocery', 'Quick Commerce Home', [
            'home_type' => 'category_wise',
            'tabs' => $tabs,
            'tab_layouts' => $tabLayouts,
            'header' => ['bg' => '#059669', 'text_color' => '#FFFFFF', 'eta_label' => '10-15 mins'],
            'sections' => [
                $this->s('hero_carousel', 'Featured Banners', ['limit' => 5]),
                $this->s('hero_cards', 'Festive Picks', $this->heroCards('grocery'), ['subtitle' => 'Tap a card to explore']),
                $this->s('info_strip', 'Why shop with us', ['limit' => 3]),
                $this->s('explore_aisles', 'Explore Your Aisles', ['limit' => 6], ['subtitle' => 'Everyday essentials, ready nearby']),
                $this->s('category_grid', 'Shop by Category', ['limit' => 8]),
                $this->s('bento_collage', 'Spotlight Deals', ['limit' => 3]),
                $this->s('nearby_stores', 'Stores Near You', ['limit' => 8]),
                $this->s('product_rail', 'Popular Near You', ['limit' => 10, 'source' => 'popular', 'product_card_design_id' => $id['fresh-clean']]),
                $this->s('bestseller_rail', 'Bestsellers', ['limit' => 10, 'product_card_design_id' => $id['blinkit-green']]),
                $this->s('product_grid', 'Handpicked For You', ['limit' => 6, 'source' => 'top_rated', 'product_card_design_id' => $id['berry-retail']]),
                $this->s('new_arrivals_rail', 'New Arrivals', ['limit' => 10, 'product_card_design_id' => $id['mint-soft']]),
                $this->s('product_rail', 'Biggest Discounts', ['limit' => 10, 'source' => 'discount', 'product_card_design_id' => $id['flash-amber']]),
                $this->s('recommended_rail', 'Recommended For You', ['limit' => 10, 'product_card_design_id' => $id['sky-minimal']]),
                $this->s('product_tabs', 'Shop by Shelf', ['limit' => 12, 'product_card_design_id' => $id['toing-pink']]),
                $this->s('tile_grid', 'Offers For You', ['limit' => 4]),
                $this->s('brands_row', 'Shop by Brand', ['limit' => 10]),
                $this->s('gift_tiers', 'Order More, Unlock More', $this->giftTiers('grocery')),
                $this->s('product_rail', 'Premium Picks', ['limit' => 10, 'source' => 'popular', 'product_card_design_id' => $id['dark-luxe']]),
            ],
        ]);

        $this->service = 'food';
        $this->accent = '#E54D32';
        $this->layout('food', 'Food Delivery Home', [
            'header' => ['bg' => '#E54D32', 'text_color' => '#FFFFFF', 'eta_label' => '20-25 mins'],
            'sections' => [
                $this->s('hero_carousel', 'Featured Offers', ['limit' => 5]),
                $this->s('hero_cards', 'Craving Something?', $this->heroCards('food')),
                $this->s('info_strip', 'Why order with us', ['items' => [['icon' => 'bolt', 'label' => '25 Min Delivery'], ['icon' => 'verified', 'label' => 'Hygiene Rated Kitchens'], ['icon' => 'local_offer', 'label' => 'Offers Every Day']]]),
                $this->s('cuisine_grid', "What's on your mind?", ['limit' => 8]),
                $this->s('bento_collage', 'Featured Cravings', ['limit' => 3]),
                $this->s('restaurant_rail', 'Featured Restaurants', ['limit' => 8]),
                $this->s('product_rail', 'Popular Dishes', ['limit' => 10, 'source' => 'popular', 'product_card_design_id' => $id['food-coral']]),
                $this->s('bestseller_rail', 'Bestselling Dishes', ['limit' => 10, 'product_card_design_id' => $id['spice-bold']]),
                $this->s('product_grid', 'Top Rated Dishes', ['limit' => 6, 'source' => 'top_rated', 'product_card_design_id' => $id['toing-pink']]),
                $this->s('new_arrivals_rail', 'New On The Menu', ['limit' => 10, 'product_card_design_id' => $id['mint-soft']]),
                $this->s('product_rail', 'Best Deals', ['limit' => 10, 'source' => 'discount', 'product_card_design_id' => $id['flash-amber']]),
                $this->s('recommended_rail', 'Chef Recommended', ['limit' => 10, 'product_card_design_id' => $id['berry-retail']]),
                $this->s('product_tabs', 'Dish Shelf', ['limit' => 12, 'product_card_design_id' => $id['sky-minimal']]),
                $this->s('product_rail', 'Pure Veg Picks', ['limit' => 10, 'source' => 'popular', 'veg_only' => true, 'product_card_design_id' => $id['fresh-clean']]),
                $this->s('offers_banner', 'Deals & Offers', ['limit' => 5]),
                $this->s('tile_grid', 'Offers For You', ['limit' => 4]),
                $this->s('nearby_stores', 'Restaurants Near You', ['limit' => 8]),
                $this->s('restaurant_grid', 'Explore All Restaurants', ['limit' => 12]),
                $this->s('gift_tiers', 'Order More, Unlock More', $this->giftTiers('food')),
            ],
        ]);
    }

    /** Starter pictures for a new media section: the service's active banners (the old table), as section-owned items. */
    private function mediaItems(int $limit): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('banners')) {
            return [];
        }

        return \App\Models\Banner::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('service_type')->orWhere('service_type', $this->service))
            ->orderBy('display_order')->take($limit)->get()
            ->map(fn ($b) => ['id' => 'm-' . $b->id, 'image' => $b->image, 'title' => (string) $b->title, 'subtitle' => (string) ($b->description ?? ''), 'pill' => '', 'cta_text' => '', 'redirect_type' => $b->link ? 'link' : 'none', 'redirect_id' => null, 'link' => (string) ($b->link ?? ''), 'enabled' => true])
            ->all();
    }

    /**
     * Category-wise Quick home: an "All" tab plus one tab per department, each with its own sections and a header
     * colour of its own. Every product section on a tab shows only that department's products and uses a different card design.
     */
    private function categoryTabs(array $id): array
    {
        $designs = array_values($id);
        $cats = \App\Models\GlobalMenuCategory::query()
            ->where('is_active', true)->where('service_type', 'grocery')->whereNull('parent_id')
            ->orderBy('display_order')->orderBy('name')->take(8)->get();
        $palette = ['#059669', '#0E7490', '#B45309', '#7C3AED', '#BE185D', '#1D4ED8', '#15803D', '#C2410C'];
        $tabs = [['key' => 'all', 'kind' => 'all', 'name' => 'All', 'icon' => '', 'image' => '', 'active' => true, 'header_bg' => '', 'header_font' => '', 'header_image' => '']];
        $layouts = [];
        foreach ($cats as $n => $c) {
            $key = (string) $c->id;
            $tabs[] = ['key' => $key, 'kind' => 'category', 'category_id' => $c->id, 'name' => '', 'icon' => '', 'image' => '', 'active' => true, 'header_bg' => $palette[$n % count($palette)], 'header_font' => '#FFFFFF', 'header_image' => ''];
            $d = fn (int $k) => $designs[($n + $k) % count($designs)];
            $layouts[$key] = ['sections' => [
                $this->s('product_rail', 'Popular in ' . $c->name, ['limit' => 10, 'source' => 'popular', 'category_id' => $c->id, 'product_card_design_id' => $d(0)]),
                $this->s('bestseller_rail', 'Bestsellers', ['limit' => 10, 'category_id' => $c->id, 'product_card_design_id' => $d(1)]),
                $this->s('product_grid', 'Top rated in ' . $c->name, ['limit' => 6, 'source' => 'top_rated', 'category_id' => $c->id, 'product_card_design_id' => $d(2)]),
                $this->s('new_arrivals_rail', 'New arrivals', ['limit' => 10, 'category_id' => $c->id, 'product_card_design_id' => $d(3)]),
                $this->s('product_rail', 'Best deals', ['limit' => 10, 'source' => 'discount', 'category_id' => $c->id, 'product_card_design_id' => $d(4)]),
            ]];
        }

        return [$tabs, $layouts];
    }

    private function tint(string $hex): string
    {
        $h = ltrim($hex, '#');
        $out = '#';
        foreach ([0, 2, 4] as $o) {
            $out .= str_pad(dechex((int) round(hexdec(substr($h, $o, 2)) * 0.08 + 255 * 0.92)), 2, '0', STR_PAD_LEFT);
        }

        return strtoupper($out);
    }

    private function menuItems(string $service, int $n, int $skip = 0): array
    {
        return \App\Models\MenuItem::query()
            ->where('is_available', true)
            ->whereHas('restaurant', fn ($r) => $r->where('service_type', $service)->where('is_verified', true))
            ->orderByRaw("(images IS NULL OR images = '[]') ASC")
            ->orderByDesc('total_orders')
            ->orderBy('price')
            ->skip($skip)->take($n)
            ->pluck('id')->all();
    }

    /** Hero cards pointing at real categories (grocery) or cuisines (food). */
    private function heroCards(string $service): array
    {
        $rows = $service === 'food'
            ? \App\Models\Cuisine::where('is_active', true)->orderByRaw('image IS NULL')->orderBy('display_order')->take(3)->get()
            : \App\Models\GlobalMenuCategory::where('is_active', true)->where('service_type', 'grocery')->whereNull('parent_id')->orderByRaw('image IS NULL')->orderBy('display_order')->take(3)->get();
        $pills = ['UPTO 40% OFF', 'FRESH', 'TRENDING'];
        $cards = [];
        foreach ($rows as $i => $r) {
            $cards[] = [
                'id' => 'card-' . ($i + 1),
                'image' => \App\Services\MediaStorage::url($r->image),
                'title' => $r->name,
                'pill' => $pills[$i] ?? '',
                'redirect_type' => 'category',
                'redirect_id' => $r->id,
            ];
        }

        return [
            'background_image' => '',
            'image_aspect' => '16:9',
            'card_radius' => 16,
            'card_bg' => '#FFFFFF',
            'pill_bg' => $service === 'food' ? '#E54D32' : '#059669',
            'pill_text_color' => '#FFFFFF',
            'cards' => $cards,
        ];
    }

    /** Two spend slabs, each unlocking real items at a token price. */
    private function giftTiers(string $service): array
    {
        $names = \App\Models\MenuItem::whereIn('id', array_merge($this->menuItems($service, 4), $this->menuItems($service, 4, 4)))->pluck('name', 'id')->all();
        $a = $this->menuItems($service, 4);
        $b = $this->menuItems($service, 4, 4);

        return [
            'header_title' => 'GIFT AT',
            'header_badge_text' => '₹1',
            'tiers' => [
                ['id' => 'tier-1', 'min_amount' => 499, 'max_amount' => 999, 'offer_price' => 1, 'theme' => 'yellow', 'product_ids' => $a, 'product_names' => array_intersect_key($names, array_flip($a))],
                ['id' => 'tier-2', 'min_amount' => 1000, 'max_amount' => null, 'offer_price' => 9, 'theme' => 'pink', 'product_ids' => $b, 'product_names' => array_intersect_key($names, array_flip($b))],
            ],
        ];
    }

    private function s(string $type, string $title, array $cfg, array $extra = []): array
    {
        // Backgrounds are plain form values: the bento block sits on the header colour and tabbed shelves on a light tint of it.
        if ($type === 'bento_collage' && ! isset($extra['bg_type'])) {
            $extra += ['bg_type' => 'color', 'bg_color' => $this->accent];
        }
        if ($type === 'product_tabs' && ! isset($extra['bg_type'])) {
            $extra += ['bg_type' => 'color', 'bg_color' => $this->tint($this->accent)];
        }
        if (in_array($type, ['hero_carousel', 'offers_banner', 'bento_collage', 'tile_grid'], true) && empty($cfg['items'])) {
            $cfg['items'] = $this->mediaItems((int) ($cfg['limit'] ?? 5));
        }

        return array_merge([
            'id' => 'sec_' . Str::lower(Str::random(8)),
            'type' => $type,
            'title' => $title,
            'enabled' => true,
            'config' => $cfg,
        ], $extra);
    }

    private function layout(string $service, string $name, array $json): void
    {
        $l = HomeBuilderLayout::where('service_slug', $service)->where('is_active', true)->orderBy('id')->first()
            ?? new HomeBuilderLayout(['service_slug' => $service, 'home_type' => 'main', 'is_active' => true]);
        $l->name = $l->name ?: $name;
        $l->draft_json = $json;
        $l->published_json = $json;
        $l->status = 'published';
        $l->published_at = now();
        $l->scheduled_publish_at = null;
        $l->save();
    }
}
