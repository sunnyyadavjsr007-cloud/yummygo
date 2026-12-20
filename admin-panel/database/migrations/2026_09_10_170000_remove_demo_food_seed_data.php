<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The earlier food seed shipped demo restaurants, menu items, banners, a coupon
 * and stock (Unsplash) cuisine images. This removes that demo data so installs
 * start from a clean catalogue. Real data entered by the store owner is
 * untouched (matched only by the exact seeded names / slugs).
 */
return new class extends Migration
{
    public function up(): void
    {
        $demoRestaurantNames = [
            'Burger King',
            "Domino's Pizza",
            'Biryani By Kilo',
            "Haldiram's Sweets & Snacks",
        ];

        if (Schema::hasTable('restaurants')) {
            $ids = DB::table('restaurants')
                ->whereIn('name', $demoRestaurantNames)
                ->pluck('id');

            if ($ids->isNotEmpty()) {
                if (Schema::hasTable('menu_items')) {
                    $menuItemIds = DB::table('menu_items')->whereIn('restaurant_id', $ids)->pluck('id');
                    // Drop only master rows that were auto-created for these demo items
                    // and are not referenced by any surviving menu item.
                    if ($menuItemIds->isNotEmpty() && Schema::hasTable('master_menu_items')) {
                        $masterIds = DB::table('menu_items')
                            ->whereIn('id', $menuItemIds)
                            ->pluck('master_menu_item_id')
                            ->filter()
                            ->unique();
                        DB::table('menu_items')->whereIn('restaurant_id', $ids)->delete();
                        foreach ($masterIds as $mid) {
                            $stillUsed = DB::table('menu_items')->where('master_menu_item_id', $mid)->exists();
                            if (! $stillUsed) {
                                DB::table('master_menu_items')->where('id', $mid)->delete();
                            }
                        }
                    } else {
                        DB::table('menu_items')->whereIn('restaurant_id', $ids)->delete();
                    }
                }
                DB::table('restaurants')->whereIn('id', $ids)->delete();
            }
        }

        if (Schema::hasTable('banners')) {
            DB::table('banners')->whereIn('title', [
                'Mega Food Fest - 70% OFF',
                'Gourmet Weekend Specials - Flat ₹150 OFF',
                'Biryani & Kebabs Festival',
            ])->delete();
        }

        if (Schema::hasTable('promotions')) {
            $promo = DB::table('promotions')->where('slug', 'food-fest-70')->first();
            if ($promo) {
                if (Schema::hasTable('promotion_coupon_codes')) {
                    DB::table('promotion_coupon_codes')->where('promotion_id', $promo->id)->delete();
                }
                DB::table('promotions')->where('id', $promo->id)->delete();
            }
        }

        // Null out Unsplash stock images so real uploads show through.
        foreach (['cuisines', 'global_menu_categories'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'image')) {
                DB::table($table)->where('image', 'like', '%images.unsplash.com%')->update(['image' => null]);
            }
        }
        if (Schema::hasTable('home_sections')) {
            DB::table('home_sections')
                ->where('subtitle', 'Amul, Britannia, Nestlé, Cadbury, Tata & more')
                ->update(['subtitle' => 'Shop your favourite grocery brands']);
        }
    }

    public function down(): void
    {
        // No-op: demo data is intentionally not restored.
    }
};
