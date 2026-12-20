<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeSection extends Model
{
    public const TYPES = [
        'banner_carousel' => 'Banner Carousel',
        'hero_banner' => 'Hero Banner',
        'restaurant_grid' => 'Store Grid',
        'cuisine_grid' => 'Cuisine Grid',
        'custom_section' => 'Custom Section',
        'featured_restaurants' => 'Featured Stores',
        'recommended_for_you' => 'Recommended For You',
        'nearby_restaurants' => 'Nearby Stores',
        'popular_restaurants' => 'Popular Stores',
        'new_arrivals' => 'New Arrivals',
        'trending_near_you' => 'Trending Near You',
        'popular_dishes' => 'Popular Dishes',
        'best_deals_rail' => 'Best Prices Deals Rail',
        'price_filter_cards' => 'Price Filter Cards',
        'discount_promo_cards' => 'Discount Promo Cards',
        'admin_offers' => 'Admin Offers',
        'home_promo' => 'Home Promo',
        'promo_banner' => 'Promo Banner (Background + Tiles)',
        'shop_by_brand' => 'Shop By Brand',
        'max_saver' => 'MaxxSaver Hero Banner',
        'saver_pass' => 'Saver Pass Card',
        'order_again' => 'Order Again / Quick Reorder',
        'benefits_strip' => 'Trust & Delivery Benefits Strip',
        'prescription_banner' => 'Prescription Upload Banner (Pharmacy)',
        'flash_sale' => 'Flash Sale (countdown timer)',
    ];

    public const SOURCES = [
        'auto' => 'Automatic',
        'manual' => 'Manual selection',
    ];

    public const RESTAURANT_SCOPES = [
        'featured' => 'Featured stores',
        'top_rated' => 'Top rated stores',
        'latest' => 'Newest stores',
        'most_ordered' => 'Most ordered stores',
        'pure_veg' => 'Pure veg stores',
        'open_now' => 'Open now stores',
    ];

    protected $fillable = [
        'title',
        'subtitle',
        'service_type',
        'section_type',
        'data_source',
        'configuration',
        'display_order',
        'is_active',
        'starts_at',
        'ends_at',
    ];

    protected $casts = [
        'configuration' => 'array',
        'display_order' => 'integer',
        'is_active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function isLive(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->starts_at !== null && now()->lt($this->starts_at)) {
            return false;
        }

        if ($this->ends_at !== null && now()->gt($this->ends_at)) {
            return false;
        }

        return true;
    }
}
