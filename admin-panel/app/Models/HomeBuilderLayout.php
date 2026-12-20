<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeBuilderLayout extends Model
{
    protected $fillable = [
        'name',
        'service_slug',
        'home_type',
        'status',
        'is_active',
        'draft_json',
        'published_json',
        'tabs_draft',
        'tabs_published',
        'published_at',
        'scheduled_publish_at',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'draft_json' => 'array',
        'published_json' => 'array',
        'tabs_draft' => 'array',
        'tabs_published' => 'array',
        'published_at' => 'datetime',
        'scheduled_publish_at' => 'datetime',
    ];

    /** The draft becomes the live layout; any pending schedule is cleared. */
    public function publishDraft(): void
    {
        $this->forceFill([
            'published_json' => $this->draft_json,
            'tabs_published' => $this->tabs_draft,
            'status' => 'published',
            'published_at' => now(),
            'scheduled_publish_at' => null,
        ])->save();
    }

    /** True when the draft holds changes the live copy does not have. */
    public function hasUnpublishedChanges(): bool
    {
        return $this->status === 'published'
            && json_encode($this->draft_json) !== json_encode($this->published_json);
    }

    /**
     * Service-specific section types so each service's Home Layout form shows only relevant widgets.
     */
    public static function sectionTypesForService(string $serviceSlug): array
    {
        return match ($serviceSlug) {
            'food', 'dining' => [
                'hero_carousel' => 'Hero Banner Carousel',
                'bento_collage' => 'Bento Collage (3-Card Spotlight)',
                'category_grid' => 'Cuisine-Based Categories Grid (Default)',
                'cuisine_grid' => 'Cuisine / Cravings Strip (Toing Style)',
                'product_rail' => 'Meals & Popular Dishes Rail',
                'restaurant_rail' => 'Featured Restaurants Spotlight Rail',
                'restaurant_grid' => 'Explore All Restaurants (With Dish Carousel)',
                'offers_banner' => 'Active Offers & Deals Banner',
                'bestseller_rail' => 'Bestselling Dishes Rail (Uses Product Card Builder)',
                'new_arrivals_rail' => 'New On The Menu Rail (Uses Product Card Builder)',
                'recommended_rail' => 'Recommended Dishes Rail (Uses Product Card Builder)',
                'product_grid' => 'Dish Grid 2-Col (Uses Product Card Builder)',
                'product_tabs' => 'Tabbed Dish Shelf (Uses Product Card Builder)',
                'info_strip' => 'Promise / Trust Info Strip',
                'tile_grid' => 'Promo Tile Grid (With Offer Pills)',
                'nearby_stores' => 'Restaurants Near You (Geo-Filtered, With Distance)',
                'brands_row' => 'Shop by Brand Strip',
                'gift_tiers' => 'Tiered Gift Offer (Order ₹X, Get Dish At ₹Y)',
                'hero_cards' => 'Hero With Cards (Festive Picture + Tappable Cards)',
                'hero_canvas' => 'Hero Canvas (Free-style Layers + Animation)',
                'deals_try_new' => 'Deals: Try New Deals (Horizontal Offer Cards)',
                'deals_daily' => 'Deals: Daily Deals (Logo Spotlight Cards)',
                'deals_best_for_you' => 'Deals: Best Offers For You (2-Row Compact Grid)',
                'deals_offer_tags' => 'Deals: More Offers (Hanging Price-Tag Strip)',
            ],
            'food_deals' => [
                'deals_hero' => 'Great Offers Hero Banner',
                'deals_try_new' => 'Try New Deals (Horizontal Offer Cards)',
                'deals_daily' => 'Daily Deals (Logo Spotlight Cards)',
                'deals_best_for_you' => 'Best Offers For You (2-Row Compact Grid)',
                'deals_offer_tags' => 'More Offers (Hanging Price-Tag Strip)',
                'deals_all_restaurants' => 'All Restaurants With Offers (Categories + Full Cards)',
                'hero_carousel' => 'Hero Banner Carousel',
                'offers_banner' => 'Active Offers & Deals Banner',
            ],
            'brand_screen' => [
                'brand_hero' => 'Brand Hero Header (Logo, Banner & Info)',
                'deals_hero' => 'Deals: Great Offers Hero Banner',
                'deals_offer_tags' => 'Deals: More Offers (Animated Hanging Price-Tag Strip)',
                'hero_carousel' => 'Hero Banner Carousel',
                'bento_collage' => 'Bento Collage (3-Card Spotlight)',
                'info_strip' => 'Promise / Trust Info Strip',
                'category_grid' => 'Shop by Category Grid (4-Col Tiles)',
                'category_group' => 'Department & Subcategory Group',
                'subcategories' => 'Subcategories (Rail or Grid)',
                'explore_aisles' => 'Explore Your Aisles (Pastel Cards)',
                'tile_grid' => 'Promo Tile Grid (With Offer Pills)',
                'product_rail' => 'Brand Products Rail (Filtered by Brand)',
                'product_grid' => 'Brand Products Grid 2-Col (Filtered by Brand)',
                'product_tabs' => 'Tabbed Brand Shelf (Filtered by Brand)',
                'bestseller_rail' => 'Brand Bestsellers Rail (Filtered by Brand)',
                'new_arrivals_rail' => 'Brand New Arrivals Rail (Filtered by Brand)',
                'recommended_rail' => 'Brand Recommended Rail (Filtered by Brand)',
                'frequently_bought' => 'Frequently Bought / Buy Again',
                'recently_viewed' => 'Continue Browsing (Recently Viewed)',
                'brands_row' => 'More Brands Strip',
                'gift_tiers' => 'Tiered Gift Offer (Buy ₹X, Get Product At ₹Y)',
                'hero_cards' => 'Hero With Cards (Festive Picture + Tappable Cards)',
                'hero_canvas' => 'Hero Canvas (Free-style Layers + Animation)',
                'offers_banner' => 'Active Offers & Deals Banner',
            ],
            'parcel', 'ride', 'mobility' => [
                'hero_carousel' => 'Hero Banner Carousel',
                'bento_collage' => 'Ride & Parcel Bento Collage',
                'vehicle_tiers' => 'Vehicle Types & Fare Cards',
                'hourly_rentals' => 'Hourly Rentals Strip',
                'offers_banner' => 'Promo Banner',
            ],
            'services' => [
                'hero_carousel' => 'Hero Banner Carousel',
                'bento_collage' => 'Top Services Bento Collage',
                'category_grid' => 'Service Categories Grid',
                'explore_aisles' => 'Explore Services Cards',
                'service_packages' => 'Most Booked Services (Book Now Glass Cards)',
                'offers_banner' => 'Warranty & Offers Banner',
            ],
            default => [ // grocery, pharmacy, ecommerce (Full HyperCom Quick Commerce sections)
                'hero_carousel' => 'Hero Banner Carousel',
                'bento_collage' => 'Bento Collage (3-Card Spotlight)',
                'info_strip' => 'Promise / Trust Info Strip',
                'category_grid' => 'Shop by Category Grid (4-Col Tiles)',
                'category_group' => 'Department & Subcategory Group',
                'subcategories' => 'Subcategories (Rail or Grid)',
                'explore_aisles' => 'Explore Your Aisles (Pastel Cards)',
                'tile_grid' => 'Promo Tile Grid (With Offer Pills)',
                'product_rail' => 'Product Rail (Uses Product Card Builder)',
                'product_grid' => 'Product Grid 2-Col (Uses Product Card Builder)',
                'product_tabs' => 'Tabbed Product Shelf (Uses Product Card Builder)',
                'brands_row' => 'Shop by Brand Strip',
                'nearby_stores' => 'Nearby Stores (Geo-Filtered, With Distance)',
                'bestseller_rail' => 'Bestsellers Rail (Uses Product Card Builder)',
                'new_arrivals_rail' => 'New Arrivals Rail (Uses Product Card Builder)',
                'recommended_rail' => 'Recommended For You Rail (Uses Product Card Builder)',
                'gift_tiers' => 'Tiered Gift Offer (Buy ₹X, Get Product At ₹Y)',
                'hero_cards' => 'Hero With Cards (Festive Picture + Tappable Cards)',
                'hero_canvas' => 'Hero Canvas (Free-style Layers + Animation)',
                'frequently_bought' => 'Frequently Bought / Buy Again',
                'recently_viewed' => 'Continue Browsing (Recently Viewed)',
                'offers_banner' => 'Promo Banner',
            ],
        };
    }

    public static function starterConfig(string $serviceSlug): array
    {
        return match ($serviceSlug) {
            'food' => [
                'header' => ['bg' => '#E54D32', 'text_color' => '#FFFFFF', 'eta_label' => '20-25 mins'],
                'sections' => [
                    ['id' => 'sec_bento', 'type' => 'bento_collage', 'title' => 'Featured Cravings', 'enabled' => true, 'config' => ['limit' => 3]],
                    ['id' => 'sec_cuisines', 'type' => 'cuisine_grid', 'title' => "What's on your mind?", 'enabled' => true, 'config' => ['limit' => 8]],
                    ['id' => 'sec_rests', 'type' => 'restaurant_grid', 'title' => 'Top Restaurants Near You', 'enabled' => true, 'config' => ['limit' => 12]],
                ],
            ],
            'food_deals' => [
                'header' => ['bg' => '#2563EB', 'text_color' => '#FFFFFF', 'eta_label' => 'Great Offers'],
                'sections' => [
                    ['id' => 'sec_deals_hero', 'type' => 'deals_hero', 'title' => 'GREAT OFFERS', 'subtitle' => 'Handpicked restaurant deals & coupons', 'enabled' => true, 'config' => ['bg_color' => '#BFDBFE', 'bg_color2' => '#FFFFFF', 'accent_color' => '#2563EB']],
                    ['id' => 'sec_try_new', 'type' => 'deals_try_new', 'title' => 'TRY NEW DEALS', 'enabled' => true, 'config' => ['mode' => 'auto', 'limit' => 8, 'show_view_all' => true]],
                    ['id' => 'sec_daily', 'type' => 'deals_daily', 'title' => 'DAILY DEALS', 'enabled' => true, 'config' => ['mode' => 'auto', 'limit' => 6]],
                    ['id' => 'sec_best', 'type' => 'deals_best_for_you', 'title' => 'BEST OFFERS FOR YOU', 'enabled' => true, 'config' => ['mode' => 'auto', 'limit' => 12]],
                    ['id' => 'sec_more', 'type' => 'deals_offer_tags', 'title' => 'MORE OFFERS', 'enabled' => true, 'config' => ['mode' => 'auto', 'limit' => 10]],
                    ['id' => 'sec_all', 'type' => 'deals_all_restaurants', 'title' => 'ALL RESTAURANTS WITH OFFERS', 'enabled' => true, 'config' => ['mode' => 'auto', 'limit' => 20]],
                ],
            ],
            'brand_screen' => [
                'header' => ['bg' => '#0F766E', 'text_color' => '#FFFFFF', 'eta_label' => 'Brand Store'],
                'sections' => [
                    ['id' => 'sec_brand_hero', 'type' => 'brand_hero', 'title' => 'Brand Store', 'enabled' => true, 'config' => ['bg_color' => '#0F766E', 'text_color' => '#FFFFFF']],
                    ['id' => 'sec_brand_best', 'type' => 'bestseller_rail', 'title' => 'Bestsellers', 'enabled' => true, 'config' => ['limit' => 10]],
                    ['id' => 'sec_brand_deals', 'type' => 'product_rail', 'title' => 'Top Deals', 'enabled' => true, 'config' => ['limit' => 10, 'source' => 'discount']],
                    ['id' => 'sec_brand_all', 'type' => 'product_grid', 'title' => 'All Brand Products', 'enabled' => true, 'config' => ['limit' => 24, 'source' => 'popular', 'layout' => 'grid', 'per_row' => 2]],
                ],
            ],
            'parcel', 'ride', 'mobility' => [
                'header' => ['bg' => '#2874F0', 'text_color' => '#FFFFFF', 'eta_label' => '2 min ETA'],
                'sections' => [
                    ['id' => 'sec_bento', 'type' => 'bento_collage', 'title' => 'Ride & Parcel', 'enabled' => true, 'config' => ['limit' => 3]],
                    ['id' => 'sec_vehicles', 'type' => 'vehicle_tiers', 'title' => 'Available Vehicles', 'enabled' => true, 'config' => ['limit' => 6]],
                    ['id' => 'sec_rentals', 'type' => 'hourly_rentals', 'title' => 'Hourly Rentals', 'enabled' => true, 'config' => ['limit' => 6]],
                ],
            ],
            'services' => [
                'header' => ['bg' => '#6D28D9', 'text_color' => '#FFFFFF', 'eta_label' => 'Verified Pros'],
                'sections' => [
                    ['id' => 'sec_bento', 'type' => 'bento_collage', 'title' => 'Top Home Services', 'enabled' => true, 'config' => ['limit' => 3]],
                    ['id' => 'sec_categories', 'type' => 'category_grid', 'title' => 'Service Categories', 'enabled' => true, 'config' => ['limit' => 8]],
                    ['id' => 'sec_packages', 'type' => 'service_packages', 'title' => 'Most Booked Services', 'enabled' => true, 'config' => ['limit' => 6]],
                ],
            ],
            'pharmacy' => [
                'header' => ['bg' => '#0E7490', 'text_color' => '#FFFFFF', 'eta_label' => '20-30 mins'],
                'sections' => [
                    ['id' => 'sec_hero', 'type' => 'hero_carousel', 'title' => 'Featured Banners', 'enabled' => true, 'config' => ['limit' => 5]],
                    ['id' => 'sec_stores', 'type' => 'nearby_stores', 'title' => 'Pharmacies Near You', 'enabled' => true, 'config' => ['limit' => 8]],
                    ['id' => 'sec_popular', 'type' => 'product_rail', 'title' => 'Popular Near You', 'enabled' => true, 'config' => ['limit' => 10, 'source' => 'popular', 'product_card_design_id' => null]],
                    ['id' => 'sec_best', 'type' => 'bestseller_rail', 'title' => 'Bestsellers', 'enabled' => true, 'config' => ['limit' => 10, 'product_card_design_id' => null]],
                    ['id' => 'sec_new', 'type' => 'new_arrivals_rail', 'title' => 'New Arrivals', 'enabled' => true, 'config' => ['limit' => 10, 'product_card_design_id' => null]],
                    ['id' => 'sec_brands', 'type' => 'brands_row', 'title' => 'Shop by brand', 'enabled' => true, 'config' => ['limit' => 10]],
                    ['id' => 'sec_discounts', 'type' => 'product_rail', 'title' => 'Biggest discounts', 'enabled' => true, 'config' => ['limit' => 10, 'source' => 'discount', 'product_card_design_id' => null]],
                ],
            ],
            default => [
                'header' => ['bg' => '#059669', 'text_color' => '#FFFFFF', 'eta_label' => '10-15 mins'],
                'sections' => [
                    ['id' => 'sec_hero', 'type' => 'hero_carousel', 'title' => 'Featured Banners', 'enabled' => true, 'config' => ['limit' => 5]],
                    ['id' => 'sec_aisles', 'type' => 'explore_aisles', 'title' => 'Explore Your Aisles', 'subtitle' => 'Everyday essentials, ready nearby', 'enabled' => true, 'config' => ['limit' => 6]],
                    ['id' => 'sec_stores', 'type' => 'nearby_stores', 'title' => 'Stores Near You', 'enabled' => true, 'config' => ['limit' => 8]],
                    ['id' => 'sec_popular', 'type' => 'product_rail', 'title' => 'Popular Near You', 'enabled' => true, 'config' => ['limit' => 10, 'source' => 'popular', 'product_card_design_id' => null]],
                    ['id' => 'sec_best', 'type' => 'bestseller_rail', 'title' => 'Bestsellers', 'enabled' => true, 'config' => ['limit' => 10, 'product_card_design_id' => null]],
                    ['id' => 'sec_new', 'type' => 'new_arrivals_rail', 'title' => 'New Arrivals', 'enabled' => true, 'config' => ['limit' => 10, 'product_card_design_id' => null]],
                    ['id' => 'sec_brands', 'type' => 'brands_row', 'title' => 'Shop by brand', 'enabled' => true, 'config' => ['limit' => 10]],
                    ['id' => 'sec_discounts', 'type' => 'product_rail', 'title' => 'Biggest discounts', 'enabled' => true, 'config' => ['limit' => 10, 'source' => 'discount', 'product_card_design_id' => null]],
                ],
            ],
        };
    }
}
