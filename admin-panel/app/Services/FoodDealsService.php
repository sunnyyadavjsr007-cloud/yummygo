<?php

namespace App\Services;

use App\Models\Cuisine;
use App\Models\MenuItem;
use App\Models\PromoCode;
use App\Models\Promotion;
use App\Models\Restaurant;
use Illuminate\Support\Collection;

class FoodDealsService
{
    private const TAG_THEMES = ['blue', 'blush', 'pink', 'peach', 'purple'];

    private const DEFAULT_TAG_COLORS = [
        ['bg_color' => '#DBEAFE', 'text_color' => '#1D4ED8'],
        ['bg_color' => '#FCE7F3', 'text_color' => '#B91C1C'],
        ['bg_color' => '#FBCFE8', 'text_color' => '#9D174D'],
        ['bg_color' => '#FED7AA', 'text_color' => '#7C2D12'],
        ['bg_color' => '#EDE9FE', 'text_color' => '#5B21B6'],
    ];

    /**
     * Collect all active admin-created offers from both Promotions and PromoCodes.
     *
     * @param  array<string, mixed>  $cfg
     * @return array<int, array<string, mixed>>
     */
    public function resolveOfferTags(array $cfg, int $limit = 10): array
    {
        $mode = (string) ($cfg['mode'] ?? 'auto');
        $promoIds = $this->intList($cfg['promotion_ids'] ?? []);
        $codeIds = $this->intList($cfg['promo_code_ids'] ?? []);
        $restaurantIds = $this->intList($cfg['restaurant_ids'] ?? []);

        $offers = collect();

        $promotionsQuery = Promotion::query()
            ->active()
            ->with(['couponCodes', 'restaurant:id,name,logo_image'])
            ->orderByDesc('priority')
            ->orderByDesc('id');

        if ($mode === 'manual' && (! empty($promoIds) || ! empty($codeIds))) {
            if (! empty($promoIds)) {
                $promotionsQuery->whereIn('id', $promoIds);
            } else {
                $promotionsQuery->whereRaw('1 = 0');
            }
        } elseif (! empty($promoIds)) {
            $promotionsQuery->whereIn('id', $promoIds);
        }

        if (! empty($restaurantIds)) {
            $promotionsQuery->where(function ($q) use ($restaurantIds) {
                $q->whereNull('restaurant_id')->orWhereIn('restaurant_id', $restaurantIds);
            });
        }

        foreach ($promotionsQuery->limit($limit * 2)->get() as $promo) {
            $offers->push($this->formatPromotionOffer($promo, $offers->count()));
        }

        $codesQuery = PromoCode::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('start_date')->orWhere('start_date', '<=', now()))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()))
            ->with('restaurant:id,name,logo_image')
            ->orderByDesc('discount_value')
            ->orderByDesc('id');

        if ($mode === 'manual' && (! empty($promoIds) || ! empty($codeIds))) {
            if (! empty($codeIds)) {
                $codesQuery->whereIn('id', $codeIds);
            } else {
                $codesQuery->whereRaw('1 = 0');
            }
        } elseif (! empty($codeIds)) {
            $codesQuery->whereIn('id', $codeIds);
        }

        if (! empty($restaurantIds)) {
            $codesQuery->where(function ($q) use ($restaurantIds) {
                $q->whereNull('restaurant_id')->orWhereIn('restaurant_id', $restaurantIds);
            });
        }

        $seenCodes = $offers->pluck('code')->filter()->map(fn ($c) => strtoupper((string) $c))->all();
        foreach ($codesQuery->limit($limit * 2)->get() as $code) {
            if ($code->code && in_array(strtoupper($code->code), $seenCodes, true)) {
                continue;
            }
            $offers->push($this->formatPromoCodeOffer($code, $offers->count()));
        }

        $slotColors = is_array($cfg['card_colors'] ?? null) ? array_values($cfg['card_colors']) : [];
        $offerColors = is_array($cfg['offer_colors'] ?? null) ? $cfg['offer_colors'] : [];

        return $offers->take($limit)->values()->map(function (array $o, int $idx) use ($slotColors, $offerColors) {
            $key = ($o['source'] ?? 'promotion') . ':' . ($o['id'] ?? 0);
            $custom = is_array($offerColors[$key] ?? null)
                ? $offerColors[$key]
                : (is_array($slotColors[$idx] ?? null) ? $slotColors[$idx] : null);
            $fallback = self::DEFAULT_TAG_COLORS[$idx % count(self::DEFAULT_TAG_COLORS)];
            $o['bg_color'] = ! empty($custom['bg_color']) ? (string) $custom['bg_color'] : $fallback['bg_color'];
            $o['text_color'] = ! empty($custom['text_color']) ? (string) $custom['text_color'] : $fallback['text_color'];
            return $o;
        })->all();
    }

    /**
     * Resolve restaurant deal cards for Try New Deals, Daily Deals, Best Offers For You,
     * and All Restaurants With Offers.
     *
     * @param  array<string, mixed>  $cfg
     * @param  array<int, float>|null  $nearbyDistances
     * @return array<int, array<string, mixed>>
     */
    public function resolveDealRestaurants(array $cfg, int $limit, ?array $nearbyDistances = null): array
    {
        $mode = (string) ($cfg['mode'] ?? 'auto');
        $restaurantIds = $this->intList($cfg['restaurant_ids'] ?? []);
        $cuisineIds = $this->intList($cfg['cuisine_ids'] ?? []);
        $categoryIds = $this->intList($cfg['category_ids'] ?? []);
        $menuItemIds = $this->intList($cfg['menu_item_ids'] ?? []);
        $promoIds = $this->intList($cfg['promotion_ids'] ?? []);
        $codeIds = $this->intList($cfg['promo_code_ids'] ?? []);

        $offers = collect($this->resolveOfferTags([
            'mode' => (! empty($promoIds) || ! empty($codeIds)) ? 'manual' : 'auto',
            'promotion_ids' => $promoIds,
            'promo_code_ids' => $codeIds,
        ], 40));

        // If manual offers were picked and no explicit restaurants were set, narrow to those offers' restaurants (if restaurant-scoped)
        if (empty($restaurantIds) && (! empty($promoIds) || ! empty($codeIds))) {
            $offerRestIds = $offers->pluck('restaurant_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
            $hasGlobalOffer = $offers->contains(fn ($o) => empty($o['restaurant_id']));
            if (! empty($offerRestIds) && ! $hasGlobalOffer) {
                $restaurantIds = $offerRestIds;
            }
        }

        $orderable = function ($q) use ($categoryIds, $menuItemIds) {
            $q->where('is_available', true)
                ->where(fn ($s) => $s->whereNull('approval_status')->orWhere('approval_status', 'approved'));
            if (! empty($categoryIds)) {
                $q->whereIn('category_id', $categoryIds);
            }
            if (! empty($menuItemIds)) {
                $q->whereIn('id', $menuItemIds);
            }
        };

        $query = Restaurant::query()
            ->with('tag')
            ->where('is_verified', true)
            ->where(fn ($sq) => $sq->where('service_type', 'food')->orWhereNull('service_type'));

        if ($mode === 'manual' && ! empty($restaurantIds)) {
            $query->whereIn('id', $restaurantIds);
        } elseif (! empty($restaurantIds)) {
            $query->whereIn('id', $restaurantIds);
        } elseif (! empty($nearbyDistances)) {
            $query->whereIn('id', array_keys($nearbyDistances));
        }

        if (! empty($categoryIds) || ! empty($menuItemIds)) {
            $query->whereHas('menuItems', $orderable);
        } elseif (($cfg['require_menu'] ?? true) !== false) {
            $query->whereHas('menuItems', function ($q) {
                $q->where('is_available', true)
                    ->where(fn ($s) => $s->whereNull('approval_status')->orWhere('approval_status', 'approved'));
            });
        }

        $restaurants = $query->orderByDesc('rating')->orderByDesc('id')->get();

        // Filter by configured cuisines if set
        if (! empty($cuisineIds)) {
            $cuisineNames = Cuisine::whereIn('id', $cuisineIds)->pluck('name')->map(fn ($n) => mb_strtolower(trim((string) $n)))->all();
            $restaurants = $restaurants->filter(function (Restaurant $r) use ($cuisineIds, $cuisineNames) {
                $raw = is_array($r->cuisine) ? $r->cuisine : [];
                foreach ($raw as $val) {
                    if (is_numeric($val) && in_array((int) $val, $cuisineIds, true)) {
                        return true;
                    }
                }
                foreach ($r->cuisine_names as $name) {
                    if (in_array(mb_strtolower(trim($name)), $cuisineNames, true)) {
                        return true;
                    }
                }
                return false;
            })->values();
        }

        if ($mode === 'manual' && ! empty($restaurantIds)) {
            $orderMap = array_flip($restaurantIds);
            $restaurants = $restaurants->sortBy(fn (Restaurant $r) => $orderMap[$r->id] ?? 9999)->values();
        } elseif ($nearbyDistances !== null) {
            $restaurants = $restaurants->sortBy(fn (Restaurant $r) => $nearbyDistances[$r->id] ?? 9999.0)->values();
        }

        $restaurants = $restaurants->take($limit)->values();
        if ($restaurants->isEmpty()) {
            return [];
        }

        $itemsQuery = MenuItem::query()
            ->whereIn('restaurant_id', $restaurants->pluck('id')->all())
            ->where('is_available', true)
            ->where(fn ($s) => $s->whereNull('approval_status')->orWhere('approval_status', 'approved'));

        if (! empty($categoryIds)) {
            $itemsQuery->whereIn('category_id', $categoryIds);
        }
        if (! empty($menuItemIds)) {
            $itemsQuery->whereIn('id', $menuItemIds);
        }

        $byRestaurant = $itemsQuery
            ->orderByDesc('is_bestseller')
            ->orderByDesc('is_recommended')
            ->orderByDesc('total_orders')
            ->orderBy('id')
            ->get(['id', 'restaurant_id', 'category_id', 'name', 'description', 'price', 'discounted_price', 'images', 'is_veg', 'rating'])
            ->groupBy('restaurant_id');

        $globalOffer = $offers->first(fn ($o) => empty($o['restaurant_id']));
        $offersByRest = $offers->filter(fn ($o) => ! empty($o['restaurant_id']))->groupBy('restaurant_id');

        return $restaurants->map(function (Restaurant $r) use ($nearbyDistances, $byRestaurant, $offersByRest, $globalOffer) {
            $items = $byRestaurant->get($r->id, collect());
            $dishes = $items->take(6)->map(function (MenuItem $m) use ($r) {
                $price = (float) ($m->discounted_price ?: $m->price);
                $mrp = (float) $m->price;
                $disc = ($mrp > $price && $mrp > 0) ? (int) round((($mrp - $price) / $mrp) * 100) : 0;

                return [
                    'id' => $m->id,
                    'restaurant_id' => $r->id,
                    'restaurant_name' => $r->name,
                    'name' => $m->name,
                    'description' => $m->description ?? '',
                    'price' => $price,
                    'mrp' => $mrp,
                    'discount_percent' => $disc,
                    'rating' => $m->rating > 0 ? (float) $m->rating : null,
                    'is_veg' => (bool) ($m->is_veg ?? true),
                    'image' => $m->image ? MediaStorage::url($m->image) : null,
                ];
            })->values()->all();

            $bestOffer = $offersByRest->get($r->id)?->first() ?? $globalOffer;
            $maxItemDiscount = $items->map(function (MenuItem $m) {
                $price = (float) ($m->discounted_price ?: $m->price);
                $mrp = (float) $m->price;
                return ($mrp > $price && $mrp > 0) ? (int) round((($mrp - $price) / $mrp) * 100) : 0;
            })->max() ?: 0;

            $offerLabel = $bestOffer['ribbon_text']
                ?? ($maxItemDiscount > 0 ? "{$maxItemDiscount}% OFF select items" : null);
            $offerHeadline = $bestOffer['headline']
                ?? ($maxItemDiscount > 0 ? "Items at {$maxItemDiscount}% OFF" : ($bestOffer['title'] ?? 'Special Deal'));

            $minPrice = $items->min(fn (MenuItem $m) => (float) ($m->discounted_price ?: $m->price));
            $logo = $r->logo_image ? MediaStorage::url($r->logo_image) : null;
            $cover = ($c = $r->cover_image ?: $r->banner_image) ? MediaStorage::url($c) : null;
            $featuredDish = collect($dishes)->first(fn ($d) => ! empty($d['image'])) ?? ($dishes[0] ?? null);
            $cardImage = $featuredDish['image'] ?? $cover ?? $logo;
            $minutes = preg_match('/^\d+$/', trim((string) $r->delivery_time)) ? (int) $r->delivery_time : null;

            return [
                'id' => $r->id,
                'name' => $r->name,
                'image' => $cardImage,
                'logo' => $logo,
                'cover_image' => $cover,
                'rating' => $r->rating > 0 ? (float) $r->rating : null,
                'delivery_time' => $minutes !== null ? "{$minutes}-" . ($minutes + 5) . ' mins' : ($r->delivery_time ?: '25-30 mins'),
                'distance_km' => isset($nearbyDistances[$r->id]) ? round($nearbyDistances[$r->id], 1) : null,
                'cuisines' => $r->cuisine_text,
                'cuisine_names' => $r->cuisine_names,
                'is_pure_veg' => (bool) ($r->is_pure_veg ?? false),
                'is_open' => (bool) ($r->is_open ?? true),
                'min_price' => $minPrice ? (int) floor($minPrice) : null,
                'offer_label' => $offerLabel,
                'offer_headline' => $offerHeadline,
                'offer_code' => $bestOffer['code'] ?? null,
                'offer_id' => $bestOffer['id'] ?? null,
                'offer_source' => $bestOffer['source'] ?? null,
                'tag_image' => $r->tag_image,
                'tag' => $r->resolvedTagPayload(),
                'featured_dish' => $featuredDish,
                'top_dishes' => $dishes,
            ];
        })->values()->all();
    }

    /**
     * Resolve the "All Restaurants With Offers" section payload (cuisines strip + restaurant cards).
     *
     * @param  array<string, mixed>  $cfg
     * @param  array<int, float>|null  $nearbyDistances
     * @return array<string, mixed>
     */
    public function resolveAllOffersBlock(array $cfg, int $limit, ?array $nearbyDistances = null): array
    {
        $cuisineIds = $this->intList($cfg['cuisine_ids'] ?? []);
        $cuisines = Cuisine::query()
            ->where('is_active', true)
            ->when(! empty($cuisineIds), fn ($q) => $q->whereIn('id', $cuisineIds))
            ->orderBy('display_order')
            ->orderBy('name')
            ->limit(15)
            ->get()
            ->map(fn (Cuisine $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'image' => $c->image ? MediaStorage::url($c->image) : null,
            ])
            ->values()
            ->all();

        $restaurants = $this->resolveDealRestaurants($cfg, $limit, $nearbyDistances);

        return [
            'cuisines' => $cuisines,
            'restaurants' => $restaurants,
        ];
    }

    /**
     * Resolve the Offer Detail screen (Screenshot 4: "GET UP TO 60% OFF" + matching restaurants).
     *
     * @param  array<int, float>|null  $nearbyDistances
     * @return array<string, mixed>|null
     */
    public function resolveOfferDetail(string $source, int $id, ?array $nearbyDistances = null): ?array
    {
        $offer = null;
        $filterCfg = ['mode' => 'auto', 'require_menu' => false];

        if ($source === 'promo_code') {
            $code = PromoCode::with('restaurant:id,name,logo_image')->find($id);
            if (! $code) {
                return null;
            }
            $offer = $this->formatPromoCodeOffer($code, 1);
            $filterCfg['promo_code_ids'] = [$code->id];
            if ($code->restaurant_id) {
                $filterCfg['restaurant_ids'] = [(int) $code->restaurant_id];
            }
        } else {
            $promo = Promotion::with(['couponCodes', 'restaurant:id,name,logo_image'])->find($id);
            if (! $promo) {
                return null;
            }
            $offer = $this->formatPromotionOffer($promo, 1);
            $filterCfg['promotion_ids'] = [$promo->id];
            $targetRests = $this->intList(data_get($promo->targets, 'restaurant_ids', []));
            if ($promo->restaurant_id) {
                $targetRests[] = (int) $promo->restaurant_id;
            }
            if (! empty($targetRests)) {
                $filterCfg['restaurant_ids'] = array_values(array_unique($targetRests));
            }
            $targetCats = $this->intList(data_get($promo->targets, 'category_ids', []));
            if (! empty($targetCats)) {
                $filterCfg['category_ids'] = $targetCats;
            }
            $targetItems = $this->intList(data_get($promo->targets, 'menu_item_ids', []));
            if (! empty($targetItems)) {
                $filterCfg['menu_item_ids'] = $targetItems;
            }
        }

        $restaurants = $this->resolveDealRestaurants($filterCfg, 24, $nearbyDistances);
        // Ensure every restaurant card carries this offer's ribbon text on the offer detail screen
        $restaurants = array_map(function (array $r) use ($offer) {
            if (empty($r['offer_label']) && ! empty($offer['ribbon_text'])) {
                $r['offer_label'] = $offer['ribbon_text'];
            }
            if (empty($r['offer_code']) && ! empty($offer['code'])) {
                $r['offer_code'] = $offer['code'];
            }
            return $r;
        }, $restaurants);

        return [
            'offer' => $offer,
            'recommended_restaurants' => $restaurants,
            'restaurants' => $restaurants,
        ];
    }

    private function formatPromotionOffer(Promotion $promo, int $index): array
    {
        $type = (string) ($promo->discount_type ?? $promo->promotion_type ?? 'percentage');
        $val = (float) ($promo->discount_value ?? 0);
        $minOrder = $promo->minimum_order_amount;
        $maxDisc = data_get($promo->rewards, 'max_discount_amount');
        $sym = \App\Models\AppSetting::getValue('currency_symbol', '₹') ?: '₹';

        [$kicker, $headline, $ribbon] = $this->buildOfferCopy($type, $val, $minOrder, $maxDisc !== null ? (float) $maxDisc : null, $promo->title, $sym);

        return [
            'id' => $promo->id,
            'source' => 'promotion',
            'code' => $promo->code,
            'title' => $promo->title,
            'description' => $promo->description,
            'kicker' => $kicker,
            'headline' => $headline,
            'ribbon_text' => $ribbon,
            'discount_type' => $type,
            'discount_value' => $val,
            'min_order_amount' => $minOrder,
            'max_discount_amount' => $maxDisc !== null ? (float) $maxDisc : null,
            'restaurant_id' => $promo->restaurant_id,
            'restaurant_name' => $promo->restaurant?->name,
            'theme' => self::TAG_THEMES[$index % count(self::TAG_THEMES)],
            'banner_image' => $promo->image_url,
        ];
    }

    private function formatPromoCodeOffer(PromoCode $code, int $index): array
    {
        $type = (string) ($code->discount_type ?? 'percentage');
        $val = (float) ($code->discount_value ?? 0);
        $minOrder = $code->min_order_amount !== null ? (float) $code->min_order_amount : null;
        $maxDisc = $code->max_discount_amount !== null ? (float) $code->max_discount_amount : null;
        $sym = \App\Models\AppSetting::getValue('currency_symbol', '₹') ?: '₹';

        [$kicker, $headline, $ribbon] = $this->buildOfferCopy($type, $val, $minOrder, $maxDisc, $code->title ?: $code->code, $sym);

        return [
            'id' => $code->id,
            'source' => 'promo_code',
            'code' => $code->code,
            'title' => $code->title ?: $code->code,
            'description' => $code->description,
            'kicker' => $kicker,
            'headline' => $headline,
            'ribbon_text' => $ribbon,
            'discount_type' => $type,
            'discount_value' => $val,
            'min_order_amount' => $minOrder,
            'max_discount_amount' => $maxDisc,
            'restaurant_id' => $code->restaurant_id,
            'restaurant_name' => $code->restaurant?->name,
            'theme' => self::TAG_THEMES[$index % count(self::TAG_THEMES)],
            'banner_image' => $code->promo_image_url,
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function buildOfferCopy(string $type, float $val, ?float $minOrder, ?float $maxDisc, string $fallbackTitle, string $sym): array
    {
        $v = (int) round($val);
        $min = ($minOrder !== null && $minOrder > 0) ? (int) round($minOrder) : null;
        $max = ($maxDisc !== null && $maxDisc > 0) ? (int) round($maxDisc) : null;

        if (str_contains(strtolower($type), 'bogo') || str_contains(strtolower($type), 'buy_x')) {
            return ['enjoy', 'BUY 1 GET 1', 'Buy 1 Get 1 Free'];
        }
        if (str_contains(strtolower($type), 'free_delivery')) {
            $ribbon = $min ? "Free Delivery above {$sym}{$min}" : 'Free Delivery';
            return ['enjoy', 'FREE DELIVERY', $ribbon];
        }
        if (str_contains(strtolower($type), 'percent') && $v > 0) {
            $ribbon = $max ? "{$v}% OFF up to {$sym}{$max}" : ($min ? "{$v}% OFF above {$sym}{$min}" : "{$v}% OFF select items");
            return ['get up to', "{$v}% OFF", $ribbon];
        }
        if ($v > 0) {
            $ribbon = $min ? "{$sym}{$v} OFF above {$sym}{$min}" : "Flat {$sym}{$v} OFF";
            return ['minimum', "{$sym}{$v} OFF", $ribbon];
        }

        return ['special', strtoupper(mb_substr($fallbackTitle, 0, 14)), $fallbackTitle];
    }

    /**
     * @param  mixed  $raw
     * @return array<int, int>
     */
    private function intList(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (! is_array($raw)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('intval', $raw), fn ($id) => $id > 0)));
    }
}
