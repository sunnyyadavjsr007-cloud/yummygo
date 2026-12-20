<?php

namespace App\Http\Controllers\Api;

use Illuminate\Support\Str;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Cuisine;
use App\Models\DeliveryArea;
use App\Models\GlobalMenuCategory;
use App\Models\HomeBuilderLayout;
use App\Models\MenuItem;
use App\Models\ParcelVehicleType;
use App\Models\ProductCardDesign;
use App\Models\Promotion;
use App\Models\RideRentalPackage;
use App\Models\Service;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCategory;
use App\Models\Restaurant;
use App\Services\FoodDealsService;
use App\Services\MediaStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeLayoutApiController extends Controller
{
    /** @var array<int,int> delivery areas containing the requested coordinates */
    private array $areaIds = [];

    public function show(Request $request): JsonResponse
    {
        $service = $request->string('service', $request->string('service_type', 'grocery')->toString())->toString();
        $lat = $request->filled('lat')
            ? (float) $request->input('lat')
            : ($request->filled('latitude') ? (float) $request->input('latitude') : null);
        $lng = $request->filled('lng')
            ? (float) $request->input('lng')
            : ($request->filled('longitude') ? (float) $request->input('longitude') : null);
        $radiusKm = max(1.0, min(100.0, (float) $request->input('radius', 15.0)));

        if (in_array($service, Service::CORE_SLUGS, true) && ! Service::isEnabled($service)) {
            return response()->json([
                'success' => false,
                'code' => 'service_disabled',
                'message' => 'This service is currently unavailable.',
            ], 403);
        }

        $layout = HomeBuilderLayout::query()
            ->where('service_slug', $service)
            ->where('is_active', true)
            ->orderByDesc('published_at')
            ->orderByDesc('updated_at')
            ->first();

        // A draft scheduled for a set time goes live on the first request after that time (no cron needed).
        if ($layout && $layout->scheduled_publish_at && $layout->scheduled_publish_at->lte(now())) {
            $layout->publishDraft();
        }

        $raw = $layout?->published_json
            ?: $layout?->draft_json
            ?: HomeBuilderLayout::starterConfig($service);

        $platform = $request->string('platform', 'app')->toString();
        $tab = $request->filled('category') ? $request->string('category')->toString() : null;
        $brandId = $request->filled('brand_id') ? (int) $request->input('brand_id') : null;

        // The same area asks for the same home all day, so the finished payload is kept for a minute: a burst of
        // customers costs one build instead of 40+ queries each. Coordinates are rounded to ~100 m so the cache
        // is shared; anything saved in the builder changes the key straight away (layout id + updated time).
        $key = 'home-layout:' . md5(implode('|', [
            $service, $platform, $tab ?? '-', $brandId ?? '-', $lat === null ? '-' : round($lat, 3), $lng === null ? '-' : round($lng, 3), $radiusKm,
            $layout?->id ?? 0, $layout?->updated_at?->timestamp ?? 0, $layout?->published_at?->timestamp ?? 0,
        ]));
        $hasCustomLayout = $layout !== null;
        $payload = \Illuminate\Support\Facades\Cache::remember($key, 60, function () use ($service, $raw, $lat, $lng, $radiusKm, $platform, $tab, $brandId, $hasCustomLayout) {
            $built = $this->payloadFor($service, $raw, $lat, $lng, $radiusKm, $platform, false, $tab, $brandId);
            $built['has_custom_layout'] = $hasCustomLayout;
            return $built;
        });

        return response()->json($payload);
    }

    /**
     * Offer Detail Screen payload (when tapping an offer tag like "60% OFF" on the Restaurant Deals screen).
     */
    public function foodDealOffer(Request $request, string $source, int $id): JsonResponse
    {
        $lat = $request->filled('lat') ? (float) $request->input('lat') : null;
        $lng = $request->filled('lng') ? (float) $request->input('lng') : null;
        $radiusKm = max(1.0, min(100.0, (float) $request->input('radius', 15.0)));

        $nearbyDistances = $this->nearbyRestaurantDistances('food', $lat, $lng, $radiusKm);
        $data = app(FoodDealsService::class)->resolveOfferDetail($source, $id, $nearbyDistances);

        if (! $data) {
            return response()->json([
                'success' => false,
                'message' => 'Offer not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Resolve a layout config (published, or an admin's draft when $preview is true) into exactly what the apps receive:
     * every section with its real items and the product card design it is mapped to.
     */
    public function payloadFor(string $service, array $raw, ?float $lat = null, ?float $lng = null, float $radiusKm = 15.0, string $platform = 'app', bool $preview = false, ?string $tab = null, ?int $brandId = null): array
    {
        $activeBrand = null;
        if ($service === 'brand_screen') {
            $activeBrand = $brandId
                ? Brand::find($brandId)
                : Brand::query()->where('is_active', true)->orderBy('display_order')->orderBy('name')->first();
        }
        // Category-wise home: every tab (All + one per category) owns its own sections and header look.
        $tabs = [];
        $activeTab = null;
        $header = $raw['header'] ?? ['bg' => '#059669', 'text_color' => '#FFFFFF', 'eta_label' => '15 mins'];
        $sectionsRaw = $raw['sections'] ?? [];
        if (($raw['home_type'] ?? 'single') === 'category_wise') {
            $tabs = $this->resolveTabs($service, $raw);
            $keys = array_column($tabs, 'id');
            $activeTab = ($tab !== null && in_array($tab, $keys, true)) ? $tab : ($keys[0] ?? 'all');
            $sectionsRaw = $activeTab === 'all' ? ($raw['sections'] ?? []) : (($raw['tab_layouts'][$activeTab]['sections'] ?? []));
            foreach ($tabs as $t) {
                if ($t['id'] === $activeTab) {
                    $header = array_merge($header, array_filter([
                        'bg' => $t['header']['bg'] ?? null,
                        'text_color' => $t['header']['font'] ?? null,
                        'image' => $t['header']['image'] ?? null,
                    ], fn ($v) => $v !== null && $v !== ''));
                }
            }
        }

        $nearbyDistances = $this->nearbyRestaurantDistances(
            in_array($service, ['food_deals', 'brand_screen'], true) ? ($service === 'food_deals' ? 'food' : 'grocery') : $service,
            $lat,
            $lng,
            $radiusKm
        );
        $this->areaIds = $this->matchingDeliveryAreaIds($lat, $lng);

        // Outside the delivery area nothing is offered: no tabs, no sections, only the "not serviceable" flag.
        $serviceable = $this->isServiceable($service, $lat, $lng, $nearbyDistances);
        if (! $serviceable) {
            $tabs = [];
            $sectionsRaw = [];
        }

        $defaultCard = ProductCardDesign::activeDefault();
        $cardMap = ProductCardDesign::all()->keyBy('id');

        $resolvedSections = [];
        foreach ($sectionsRaw as $sec) {
            if (($sec['enabled'] ?? true) === false) {
                continue;
            }
            if (! $preview) {
                $platforms = $sec['platforms'] ?? null;
                if (is_array($platforms) && ($platforms[$platform] ?? true) === false) {
                    continue;
                }
                if (! empty($sec['starts_at']) && now()->lt(\Illuminate\Support\Carbon::parse($sec['starts_at']))) {
                    continue;
                }
                if (! empty($sec['ends_at']) && now()->gt(\Illuminate\Support\Carbon::parse($sec['ends_at']))) {
                    continue;
                }
            }

            $type = $sec['type'] ?? 'product_rail';
            $cfg = is_array($sec['config'] ?? null) ? $sec['config'] : [];
            if ($service === 'brand_screen' && $activeBrand) {
                $cfg['brand_id'] = $activeBrand->id;
            }
            $limit = max(1, min(30, (int) ($cfg['limit'] ?? 10)));
            $cardDesignId = $cfg['product_card_design_id'] ?? null;
            $cardConfig = ($cardDesignId && isset($cardMap[$cardDesignId]))
                ? $cardMap[$cardDesignId]->config
                : $defaultCard->config;

            $resolvedSections[] = [
                'id' => $sec['id'] ?? uniqid('sec_'),
                'type' => $type,
                'title' => $sec['title'] ?? '',
                'subtitle' => $sec['subtitle'] ?? null,
                'badge' => $sec['badge'] ?? null,
                'margin_top' => $sec['margin_top'] ?? null,
                'margin_bottom' => $sec['margin_bottom'] ?? null,
                'radius' => $sec['radius'] ?? null,
                'bg_color' => $sec['bg_color'] ?? null,
                'text_color' => $sec['text_color'] ?? null,
                'bg_type' => $sec['bg_type'] ?? null,
                'bg_color2' => $sec['bg_color2'] ?? null,
                'bg_gradient' => $sec['bg_gradient'] ?? null,
                'bg_image' => ! empty($sec['bg_image']) ? (preg_match('#^https?://#', (string) $sec['bg_image']) ? $sec['bg_image'] : MediaStorage::url((string) $sec['bg_image'])) : null,
                'bg_fit' => $sec['bg_fit'] ?? null,
                'bg_overlay' => $sec['bg_overlay'] ?? null,
                'bg_overlay_opacity' => $sec['bg_overlay_opacity'] ?? null,
                'padding_v' => $sec['padding_v'] ?? null,
                'padding_h' => $sec['padding_h'] ?? null,
                'margin_h' => $sec['margin_h'] ?? null,
                'config' => $cfg,
                'product_card_design' => $cardConfig,
                'product_card_design_id' => $cardDesignId && isset($cardMap[$cardDesignId]) ? (int) $cardDesignId : null,
                'items' => $this->resolveItems($type, $service, $cfg, $limit, $lat, $lng, $nearbyDistances, $activeTab),
            ];
        }

        return [
            'success' => true,
            'service' => $service,
            'location' => [
                'lat' => $lat,
                'lng' => $lng,
                'radius_km' => $radiusKm,
                'nearby_stores_count' => $nearbyDistances === null ? null : count($nearbyDistances),
                'delivery_area_ids' => $this->areaIds,
                'serviceable' => $serviceable,
            ],
            'header' => $header,
            'home_type' => $raw['home_type'] ?? 'single',
            'category_tabs' => $tabs,
            'active_tab' => $activeTab,
            'default_product_card' => $defaultCard->config,
            'sections' => $resolvedSections,
        ];
    }

    public function productCardDesigns(): JsonResponse
    {
        $default = ProductCardDesign::activeDefault();
        $all = ProductCardDesign::orderByDesc('is_default')->get(['id', 'name', 'slug', 'layout_mode', 'is_default', 'config']);

        return response()->json([
            'success' => true,
            'default' => $default->config,
            'data' => $all,
        ]);
    }

    /**
     * Quick Commerce / Food: serviceable when a store is in range.
     * Every other service (parcel, services, fashion, electronics, ...): serviceable inside any active delivery area
     * (or everywhere when none are defined).
     */
    private function isServiceable(string $service, ?float $lat, ?float $lng, ?array $nearbyDistances): bool
    {
        if ($lat === null || $lng === null) {
            return true;
        }
        if ($nearbyDistances !== null) {
            // Same rule as checkout: when delivery areas exist the customer must be inside one AND a store must reach them.
            if (DeliveryArea::active()->exists() && $this->areaIds === []) {
                return false;
            }

            return count($nearbyDistances) > 0;
        }
        if (DeliveryArea::active()->exists()) {
            return $this->areaIds !== [];
        }

        return true;
    }

    /**
     * Restaurant / store cards for the home layout.
     *
     * - Only stores that can actually be ordered from (at least one available, approved menu item) are listed;
     *   set `require_menu` to false in the section config to list every verified store.
     * - Every card carries real cuisine names, a rating only when there is one, a delivery time label,
     *   the lowest price and up to six top dishes (loaded per store - an eager-load LIMIT would apply to the
     *   whole query, which left all but the first store without dishes).
     */
    private function resolveRestaurantCards(string $service, array $cfg, int $limit, ?array $nearbyDistances): array
    {
        $requireMenu = ($cfg['require_menu'] ?? true) !== false;
        $orderable = function ($q) {
            $q->where('is_available', true)
                ->where(fn ($s) => $s->whereNull('approval_status')->orWhere('approval_status', 'approved'));
        };

        $restaurants = Restaurant::query()
            ->with('tag')
            ->where('is_verified', true)
            ->when($service === 'food', fn ($q) => $q->where(fn ($sq) => $sq->where('service_type', 'food')->orWhereNull('service_type')))
            ->when($service !== 'food', fn ($q) => $q->where('service_type', $service))
            ->when($nearbyDistances !== null, fn ($q) => $q->whereIn('id', array_keys($nearbyDistances) ?: [-1]))
            ->when($requireMenu, fn ($q) => $q->whereHas('menuItems', $orderable))
            ->orderByDesc('rating')
            ->get()
            ->sortBy(fn (Restaurant $r) => $nearbyDistances[$r->id] ?? 9999.0)
            ->take($limit)
            ->values();

        if ($restaurants->isEmpty()) {
            return [];
        }

        $itemsQuery = MenuItem::query()->whereIn('restaurant_id', $restaurants->pluck('id')->all());
        $orderable($itemsQuery);
        $byRestaurant = $itemsQuery
            ->orderByDesc('is_bestseller')->orderByDesc('is_recommended')->orderByDesc('total_orders')->orderBy('id')
            ->get(['id', 'restaurant_id', 'name', 'description', 'price', 'discounted_price', 'images', 'is_veg', 'rating', 'is_bestseller', 'is_recommended', 'total_orders'])
            ->groupBy('restaurant_id');

        return $restaurants->map(function (Restaurant $r) use ($nearbyDistances, $byRestaurant) {
            $items = $byRestaurant->get($r->id, collect());
            $dishes = $items->take(6)->map(function (MenuItem $m) use ($r) {
                $price = (float) ($m->discounted_price ?: $m->price);

                return [
                    'id' => $m->id,
                    'restaurant_id' => $r->id,
                    'restaurant_name' => $r->name,
                    'name' => $m->name,
                    'description' => $m->description ?? '',
                    'price' => $price,
                    'mrp' => (float) $m->price,
                    'rating' => $m->rating > 0 ? (float) $m->rating : null,
                    'is_veg' => (bool) ($m->is_veg ?? true),
                    'image' => $m->image ? MediaStorage::url($m->image) : null,
                ];
            })->values()->all();
            $minPrice = $items->min(fn (MenuItem $m) => (float) ($m->discounted_price ?: $m->price));

            $logo = $r->logo_image ? MediaStorage::url($r->logo_image) : null;
            $cover = ($c = $r->cover_image ?: $r->banner_image) ? MediaStorage::url($c) : null;
            $minutes = preg_match('/^\d+$/', trim((string) $r->delivery_time)) ? (int) $r->delivery_time : null;

            return [
                'id' => $r->id,
                'name' => $r->name,
                // square thumbnail first (logo), then the wide cover
                'image' => $logo ?: $cover,
                'logo' => $logo,
                'cover_image' => $cover,
                // null until the store has real ratings - the app shows "New" instead of 0.0
                'rating' => $r->rating > 0 ? (float) $r->rating : null,
                'delivery_time' => $minutes !== null ? "{$minutes} mins" : ($r->delivery_time ?: '25-30 mins'),
                'distance_km' => isset($nearbyDistances[$r->id]) ? round($nearbyDistances[$r->id], 1) : null,
                'cuisines' => $r->cuisine_text,
                'cuisine_names' => $r->cuisine_names,
                'is_open' => (bool) ($r->is_open ?? true),
                'min_price' => $minPrice ? (int) floor($minPrice) : null,
                'menu_count' => $items->count(),
                'top_dishes' => $dishes,
                'tag_image' => $r->tag_image,
                'tag' => $r->resolvedTagPayload(),
            ];
        })->values()->all();
    }

    private function resolveItems(
        string $type,
        string $service,
        array $cfg,
        int $limit,
        ?float $lat = null,
        ?float $lng = null,
        ?array $nearbyDistances = null,
        ?string $activeTab = null,
    ): array {
        if ($service === 'services' && in_array($type, ['category_grid', 'explore_aisles', 'category_group'], true)) {
            return ServiceCategory::active()->orderBy('sort_order')->limit($limit)->get()
                ->map(fn (ServiceCategory $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'service_type' => 'services',
                    'icon' => $c->icon,
                    'image' => $c->image_url,
                    'description' => $c->description ?? '',
                    'card_background_color' => $c->card_color,
                    'children' => [],
                ])->values()->all();
        }

        if ($service === 'services' && in_array($type, ['product_rail', 'product_grid', 'product_tabs', 'bestseller_rail', 'new_arrivals_rail', 'recommended_rail', 'service_packages', 'bento_collage'], true)) {
            return ServiceCatalogItem::active()
                ->whereHas('category', fn ($q) => $q->where('is_active', true))
                ->when(! empty($cfg['category_id']), fn ($q) => $q->where('service_category_id', (int) $cfg['category_id']))
                ->orderByDesc('is_popular')->orderByDesc('bookings_count')->orderBy('sort_order')
                ->limit($limit)->get()
                ->map(function (ServiceCatalogItem $i) {
                    $price = (float) $i->price;
                    $mrp = (float) ($i->mrp ?: $i->price);

                    return [
                        'id' => $i->id,
                        'service_id' => $i->id,
                        'category_id' => $i->service_category_id,
                        'name' => $i->name,
                        'description' => $i->description ?? '',
                        'unit' => $i->duration_mins . ' mins',
                        'price' => $price,
                        'mrp' => $mrp,
                        'discount_percent' => ($mrp > $price && $mrp > 0) ? (int) round((($mrp - $price) / $mrp) * 100) : 0,
                        'rating' => (float) $i->rating,
                        'image' => $i->image_url,
                        'eta' => $i->warranty_days ? $i->warranty_days . '-day warranty' : 'Verified pro',
                    ];
                })->values()->all();
        }

        if ($type === 'hourly_rentals') {
            return RideRentalPackage::query()->where('is_active', true)->orderBy('sort_order')->limit($limit)->get()
                ->map(fn (RideRentalPackage $p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'hours' => (int) $p->hours,
                    'km_included' => (int) $p->km_included,
                    'price' => (float) $p->price,
                    'extra_km_fare' => (float) $p->extra_km_fare,
                    'extra_hour_fare' => (float) $p->extra_hour_fare,
                ])->values()->all();
        }

        return match ($type) {
            'hero_carousel', 'bento_collage', 'offers_banner', 'tile_grid' => $this->resolveMediaItems($service, $cfg, $limit),

            'info_strip' => $cfg['items'] ?? [
                ['icon' => 'bolt', 'label' => '10-15 Min Delivery'],
                ['icon' => 'verified', 'label' => '100% Fresh & Sealed'],
                ['icon' => 'local_offer', 'label' => 'Everyday Low Prices'],
            ],

            'gift_tiers' => $this->resolveGiftTiers($service, $cfg),

            'hero_cards' => $this->resolveHeroCards($service, $cfg),

            'hero_canvas' => $this->resolveHeroCanvas($service, $cfg),

            'recently_viewed' => [],

            'subcategories' => (function () use ($service, $cfg, $limit, $activeTab) {
                $parentId = ! empty($cfg['parent_category_id'])
                    ? (int) $cfg['parent_category_id']
                    : (($activeTab !== null && ctype_digit($activeTab)) ? (int) $activeTab : null);

                return GlobalMenuCategory::query()
                    ->where('is_active', true)
                    ->where('service_type', $service === 'food' ? 'food' : 'grocery')
                    ->when($parentId !== null, fn ($q) => $q->where('parent_id', $parentId), fn ($q) => $q->whereNotNull('parent_id'))
                    ->orderBy('display_order')
                    ->orderBy('name')
                    ->limit($limit)
                    ->get()
                    ->map(fn (GlobalMenuCategory $c) => [
                        'id' => $c->id,
                        'parent_id' => $c->parent_id,
                        'name' => $c->name,
                        'image' => $c->image ? MediaStorage::url($c->image) : null,
                        'icon' => $c->icon ? MediaStorage::url($c->icon) : null,
                        'is_featured' => (bool) $c->is_featured,
                        'description' => $c->description ?? '',
                    ])->values()->all();
            })(),

            'brand_hero' => (function () use ($cfg) {
                $b = ! empty($cfg['brand_id'])
                    ? Brand::find((int) $cfg['brand_id'])
                    : Brand::query()->where('is_active', true)->orderBy('display_order')->orderBy('name')->first();
                if (! $b) {
                    return [];
                }
                $count = MenuItem::query()
                    ->where('brand_id', $b->id)
                    ->where('is_available', true)
                    ->where(fn ($a) => $a->whereNull('approval_status')->orWhere('approval_status', 'approved'))
                    ->count();
                return [[
                    'id' => $b->id,
                    'name' => $b->name,
                    'logo' => $b->image ? MediaStorage::url($b->image) : null,
                    'description' => $b->description ?? '',
                    'product_count' => $count,
                    'bg_color' => (string) ($cfg['bg_color'] ?? '#0F766E'),
                    'text_color' => (string) ($cfg['text_color'] ?? '#FFFFFF'),
                    'banner_image' => ! empty($cfg['banner_image']) ? MediaStorage::url((string) $cfg['banner_image']) : null,
                ]];
            })(),

            'category_grid', 'explore_aisles', 'category_group' => (function () use ($service, $type, $cfg, $limit) {
                $items = match (true) {
                    $service === 'food' => $this->resolveFoodCuisineCategories($limit),
                    in_array($service, ['grocery', 'brand_screen'], true) => GlobalMenuCategory::query()
                        ->where('is_active', true)
                        ->whereNull('parent_id')
                        ->when($service === 'grocery', fn ($q) => $q->where('service_type', 'grocery'))
                        ->when($service === 'brand_screen' && ! empty($cfg['brand_id']), fn ($q) => $q->whereHas('menuItems', fn ($m) => $m->where('brand_id', (int) $cfg['brand_id'])->where('is_available', true)))
                        ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('display_order')->orderBy('name')])
                        ->orderByDesc('is_featured')
                        ->orderBy('display_order')
                        ->orderBy('name')
                        ->limit($limit)
                        ->get()
                        ->map(fn (GlobalMenuCategory $c) => [
                            'id' => $c->id,
                            'name' => $c->name,
                            'service_type' => $c->service_type,
                            'image' => $c->image ? MediaStorage::url($c->image) : null,
                            'icon' => $c->icon ? MediaStorage::url($c->icon) : null,
                            'banner' => $c->banner ? MediaStorage::url($c->banner) : null,
                            'is_featured' => (bool) $c->is_featured,
                            'header_bg_color' => $c->header_bg_color,
                            'header_font_color' => $c->header_font_color,
                            'search_hints' => array_values((array) ($c->search_hints ?? [])),
                            'description' => $c->description ?? '',
                            'children' => $c->children->map(fn (GlobalMenuCategory $sub) => [
                                'id' => $sub->id,
                                'name' => $sub->name,
                                'image' => $sub->image ? MediaStorage::url($sub->image) : null,
                            ])->values()->all(),
                        ])
                        ->values()
                        ->all(),
                    default => [],
                };

                if ($type === 'explore_aisles' && is_array($cfg['brand_redirects'] ?? null) && ! empty($cfg['brand_redirects'])) {
                    $map = $cfg['brand_redirects'];
                    $brandIds = array_values(array_unique(array_filter(array_map('intval', array_values($map)))));
                    $brandsById = ! empty($brandIds)
                        ? Brand::whereIn('id', $brandIds)->get(['id', 'name', 'image'])->keyBy('id')
                        : collect();
                    $items = array_map(function (array $it) use ($map, $brandsById) {
                        $catId = (string) ($it['id'] ?? '');
                        $mappedBrandId = isset($map[$catId]) ? (int) $map[$catId] : 0;
                        if ($mappedBrandId > 0 && $brandsById->has($mappedBrandId)) {
                            $b = $brandsById->get($mappedBrandId);
                            $it['redirect_type'] = 'brand';
                            $it['brand_id'] = $b->id;
                            $it['brand_name'] = $b->name;
                            $it['brand_logo'] = $b->image ? MediaStorage::url($b->image) : null;
                        }
                        return $it;
                    }, $items);
                }

                return $items;
            })(),

            'cuisine_grid' => $this->resolveFoodCuisineCategories($limit),

            'brands_row' => Brand::query()
                ->where('is_active', true)
                ->when($service !== 'brand_screen', fn ($q) => $q->where(fn ($sq) => $sq->whereNull('service_type')->orWhere('service_type', $service)))
                // only brands that have something to show in this service (otherwise the brand page is empty)
                ->whereHas('menuItems', fn ($m) => $m
                    ->where('is_available', true)
                    ->where(fn ($a) => $a->whereNull('approval_status')->orWhere('approval_status', 'approved'))
                    ->whereHas('restaurant', fn ($r) => $r->when($service !== 'brand_screen', fn ($rq) => $rq->where('service_type', $service))->where('is_verified', true)))
                ->orderBy('display_order')
                ->orderBy('name')
                ->limit($limit)
                ->get()
                ->map(fn (Brand $b) => [
                    'id' => $b->id,
                    'name' => $b->name,
                    'logo' => $b->image ? MediaStorage::url($b->image) : null,
                ])
                ->values()
                ->all(),

            'restaurant_rail', 'restaurant_grid', 'nearby_stores' => $this->resolveRestaurantCards($service, $cfg, $limit, $nearbyDistances),

            'deals_hero' => [
                [
                    'title' => (string) ($cfg['title'] ?? 'GREAT OFFERS'),
                    'subtitle' => (string) ($cfg['subtitle'] ?? ''),
                    'bg_color' => (string) ($cfg['bg_color'] ?? '#BFDBFE'),
                    'bg_color2' => (string) ($cfg['bg_color2'] ?? '#FFFFFF'),
                    'accent_color' => (string) ($cfg['accent_color'] ?? '#2563EB'),
                    'banner_image' => ! empty($cfg['banner_image']) ? MediaStorage::url((string) $cfg['banner_image']) : null,
                ],
            ],

            'deals_try_new', 'deals_daily', 'deals_best_for_you' => app(FoodDealsService::class)
                ->resolveDealRestaurants($cfg, $limit, $nearbyDistances),

            'deals_offer_tags' => app(FoodDealsService::class)
                ->resolveOfferTags($cfg, $limit),

            'deals_all_restaurants' => [
                app(FoodDealsService::class)->resolveAllOffersBlock($cfg, $limit, $nearbyDistances),
            ],

            'vehicle_tiers' => ParcelVehicleType::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->limit($limit)
                ->get()
                ->map(fn (ParcelVehicleType $v) => [
                    'id' => $v->id,
                    'name' => $v->name,
                    'base_fare' => (float) ($v->base_fare ?? 0),
                    'per_km_rate' => (float) ($v->per_km_fare ?? 0),
                    'max_weight_kg' => (float) ($v->max_weight_kg ?? 0),
                    'image' => ($v->image ?: $v->icon) ? MediaStorage::url($v->image ?: $v->icon) : null,
                ])
                ->values()
                ->all(),

            default => ! in_array($service, ['grocery', 'food', 'pharmacy', 'brand_screen'], true)
                ? []
                : $this->resolveProducts($type, $service, $cfg, $limit, $nearbyDistances),
        };
    }

    /**
     * Product rails/grids. `config.source` (or the dedicated section type) picks the ranking:
     * popular | discount | bestseller | new | recommended.
     */
    private function resolveProducts(string $type, string $service, array $cfg, int $limit, ?array $nearbyDistances): array
    {
        $source = match ($type) {
            'bestseller_rail' => 'bestseller',
            'new_arrivals_rail' => 'new',
            'recommended_rail' => 'recommended',
            default => (string) ($cfg['source'] ?? 'popular'),
        };

        return MenuItem::query()
            ->where('is_available', true)
            ->where(fn ($q) => $q->whereNull('approval_status')->orWhere('approval_status', 'approved'))
            ->where(fn ($q) => $q->whereNull('track_inventory')->orWhere('track_inventory', false)->orWhere('stock_quantity', '>', 0))
            ->with('restaurant:id,name,service_type,delivery_time')
            ->whereHas('restaurant', fn ($rq) => $rq->when($service !== 'brand_screen', fn ($sq) => $sq->where('service_type', $service))->where('is_verified', true))
            ->when($service !== 'brand_screen' && $nearbyDistances !== null, fn ($q) => $q->whereIn('restaurant_id', array_keys($nearbyDistances) ?: [-1]))
            ->when($source === 'discount', fn ($q) => $q->whereNotNull('discounted_price')->where('discounted_price', '>', 0)->whereColumn('discounted_price', '<', 'price'))
            ->when($source === 'bestseller', fn ($q) => $q->where('is_bestseller', true))
                        ->when($source === 'recommended', fn ($q) => $q->where('is_recommended', true))
            ->when(! empty($cfg['category_id']), fn ($q) => $q->whereIn('category_id', GlobalMenuCategory::query()->where('parent_id', (int) $cfg['category_id'])->pluck('id')->push((int) $cfg['category_id'])->all()))
            ->when(! empty($cfg['brand_id']), fn ($q) => $q->where('brand_id', (int) $cfg['brand_id']))
            ->when($source === 'manual', fn ($q) => $q->whereIn('id', array_values(array_filter(array_map('intval', (array) ($cfg['manual_product_ids'] ?? [])))) ?: [-1]))
            ->when(! empty($cfg['veg_only']), fn ($q) => $q->where('is_veg', true))
            ->orderByDesc(match ($source) {
                'popular' => 'total_orders',
                'top_rated' => 'rating',
                default => 'id',
            })
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function (MenuItem $m) {
                $price = (float) ($m->discounted_price ?: $m->price);
                $mrp = (float) $m->price;
                $disc = ($mrp > $price && $mrp > 0) ? (int) round((($mrp - $price) / $mrp) * 100) : 0;
                $custom = is_array($m->custom_fields) ? $m->custom_fields : [];

                return [
                    'id' => $m->id,
                    'restaurant_id' => $m->restaurant_id,
                    'restaurant_name' => $m->restaurant?->name ?? '',
                    'category_id' => $m->category_id ?? null,
                    'brand_id' => $m->brand_id ?? null,
                    'name' => $m->name,
                    'description' => $m->description ?? '',
                    'unit' => $m->unit ?: ($custom['unit'] ?? ($custom['weight'] ?? '')),
                    'slug' => $m->slug,
                    'images' => collect($m->images ?? [])->filter()->map(fn ($i) => Str::startsWith($i, 'http') ? $i : MediaStorage::url($i))->values()->all(),
                    'specifications' => collect($custom)->filter(fn ($v, $k) => $v !== '' && $v !== null)->map(fn ($v, $k) => ['label' => (string) $k, 'value' => is_array($v) ? implode(', ', array_filter(array_map(fn ($x) => is_scalar($x) ? (string) $x : '', $v))) : (string) $v])->values()->all(),
                    'price' => $price,
                    'mrp' => $mrp,
                    'discount_percent' => $disc,
                    'rating' => (float) ($m->rating ?? 0),
                    'is_veg' => (bool) ($m->is_veg ?? true),
                    'image' => $m->image ? MediaStorage::url($m->image) : null,
                    'eta' => $m->restaurant?->delivery_time ?? '15 mins',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Pictures owned by the section itself (Home Layout Builder media form): image, text, button and where a tap goes.
     * Items can be switched off or scheduled individually.
     */
    private function resolveMediaItems(string $service, array $cfg, int $limit): array
    {
        $out = [];
        foreach ((array) ($cfg['items'] ?? []) as $i => $m) {
            $m = (array) $m;
            if (($m['enabled'] ?? true) === false) {
                continue;
            }
            if (! empty($m['starts_at']) && now()->lt(\Illuminate\Support\Carbon::parse($m['starts_at']))) {
                continue;
            }
            if (! empty($m['ends_at']) && now()->gt(\Illuminate\Support\Carbon::parse($m['ends_at']))) {
                continue;
            }
            $img = $m['image'] ?? null;
            $title = trim((string) ($m['title'] ?? ''));
            if (! $img && $title === '') {
                continue;
            }
            $type = in_array($__v = $m['redirect_type'] ?? 'none', ['category', 'product', 'store', 'link', 'none'], true) ? $__v : 'none';
            $rid = (int) ($m['redirect_id'] ?? 0);
            $link = trim((string) ($m['link'] ?? ''));
            $item = [
                'id' => (string) ($m['id'] ?? 'm-' . ($i + 1)),
                'title' => $title,
                'subtitle' => trim((string) ($m['subtitle'] ?? '')),
                'tag' => trim((string) ($m['pill'] ?? '')) ?: null,
                'cta_text' => trim((string) ($m['cta_text'] ?? '')),
                'image' => $img ? (preg_match('#^https?://#', (string) $img) ? $img : MediaStorage::url((string) $img)) : null,
                'redirect_type' => ($type === 'link' ? ($link !== '' ? 'link' : 'none') : ($rid > 0 ? $type : 'none')),
                'redirect_id' => $rid ?: null,
                'redirect_name' => $title,
                'link' => $type === 'link' && $link !== '' ? $link : null,
            ];
            if ($type === 'product' && $rid > 0) {
                $item['product'] = $this->resolveProducts('product_rail', $service, ['source' => 'manual', 'manual_product_ids' => [$rid]], 1, null)[0] ?? null;
            }
            $out[] = $item;
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /** The tab strip of a category-wise home. A category tab shows the live category (name, picture, sub-categories). */
    private function resolveTabs(string $service, array $raw): array
    {
        $out = [];
        foreach ((array) ($raw['tabs'] ?? []) as $t) {
            $t = (array) $t;
            if (($t['active'] ?? true) === false) {
                continue;
            }
            $kind = $t['kind'] ?? 'custom';
            $key = (string) ($t['key'] ?? '');
            $img = static fn ($v) => $v ? (preg_match('#^https?://#', (string) $v) ? $v : MediaStorage::url((string) $v)) : null;
            $palette = ['#059669', '#2563EB', '#D97706', '#E11D48', '#7C3AED', '#0D9488', '#EA580C', '#0284C7'];
            $customBg = trim((string) ($t['header_bg'] ?? ''));
            $header = ['bg' => $customBg !== '' ? $customBg : null, 'font' => $t['header_font'] ?? null, 'image' => $img($t['header_image'] ?? null)];
            if ($kind === 'all') {
                $out[] = ['id' => 'all', 'kind' => 'all', 'name' => trim((string) ($t['name'] ?? '')) ?: 'All', 'icon' => $t['icon'] ?? null, 'image' => $img($t['image'] ?? null), 'header' => $header, 'children' => []];
            } elseif ($kind === 'category') {
                $cat = ! empty($t['category_id'])
                    ? GlobalMenuCategory::query()->where('id', (int) $t['category_id'])->where('is_active', true)
                        ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('display_order')->orderBy('name')])->first()
                    : null;
                if (! $cat) {
                    continue;
                }
                if ($header['bg'] === null) {
                    $header['bg'] = $palette[$cat->id % count($palette)];
                }
                $out[] = [
                    'id' => (string) $cat->id, 'kind' => 'category',
                    'name' => trim((string) ($t['name'] ?? '')) ?: $cat->name,
                    'icon' => $t['icon'] ?? null,
                    'image' => $img($t['image'] ?? null) ?: ($cat->image ? MediaStorage::url($cat->image) : null),
                    'header' => $header,
                    'children' => $cat->children->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'image' => $c->image ? MediaStorage::url($c->image) : null])->values()->all(),
                ];
            } elseif ($key !== '') {
                $out[] = ['id' => $key, 'kind' => 'custom', 'name' => trim((string) ($t['name'] ?? '')) ?: 'Tab', 'icon' => $t['icon'] ?? null, 'image' => $img($t['image'] ?? null), 'header' => $header, 'children' => []];
            }
        }

        return $out;
    }

    /**
     * Tiered gift offer: "order ₹X–₹Y and pick these items at ₹Z". Old-style slabs (threshold/label/reward) still pass through.
     */
    private function resolveGiftTiers(string $service, array $cfg): array
    {
        $out = [];
        foreach (array_slice((array) ($cfg['tiers'] ?? []), 0, 6) as $i => $t) {
            $t = (array) $t;
            if (! isset($t['min_amount']) && ! isset($t['product_ids'])) {
                $out[] = $t; // legacy slab

                continue;
            }
            $min = max(0, (float) ($t['min_amount'] ?? 0));
            $max = isset($t['max_amount']) && $t['max_amount'] !== '' && $t['max_amount'] !== null ? max($min, (float) $t['max_amount']) : null;
            $offer = max(0, (float) ($t['offer_price'] ?? 1));
            $ids = array_values(array_filter(array_map('intval', (array) ($t['product_ids'] ?? []))));
            $products = $ids === [] ? [] : array_map(function (array $p) use ($offer) {
                $p['original_price'] = $p['mrp'] > $p['price'] ? $p['mrp'] : $p['price'];
                $p['gift_offer_price'] = $offer;

                return $p;
            }, $this->resolveProducts('product_rail', $service, ['source' => 'manual', 'manual_product_ids' => $ids], 40, null));
            $out[] = [
                'id' => (string) ($t['id'] ?? 'tier-' . ($i + 1)),
                'min_amount' => $min,
                'max_amount' => $max,
                'offer_price' => $offer,
                'theme' => in_array($t['theme'] ?? '', ['yellow', 'pink', 'green', 'purple', 'blue'], true) ? $t['theme'] : ['yellow', 'pink', 'green'][$i % 3],
                'products' => $products,
            ];
        }

        return $out ?: [
            ['threshold' => 499, 'label' => 'Free Delivery', 'reward' => '₹0 Delivery'],
            ['threshold' => 999, 'label' => 'Free Surprise Gift', 'reward' => 'Unlock Gift'],
        ];
    }

    /**
     * Free-style hero canvas: any number of layers (picture / GIF / WebP / Lottie, text, shape, card) placed by percent of
     * the canvas, each with rotation, opacity, an optional tap target and an optional entrance + looping animation.
     */
    private function resolveHeroCanvas(string $service, array $cfg): array
    {
        $num = static fn ($v, $d, $lo, $hi) => (isset($v) && $v !== '' && is_numeric($v)) ? round(max($lo, min($hi, (float) $v)), 2) : $d;
        $url = static fn ($v) => $v ? (preg_match('#^https?://#', (string) $v) ? $v : MediaStorage::url((string) $v)) : null;
        $pick = static fn ($v, array $allowed, string $default) => in_array($v, $allowed, true) ? $v : $default;
        $col = static fn ($v) => (is_string($v) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $v)) ? $v : '';
        $out = [];
        $prevEnd = 0;
        foreach (array_slice((array) ($cfg['layers'] ?? []), 0, 20) as $i => $l) {
            $l = (array) $l;
            if (($l['visible'] ?? true) === false) {
                continue;
            }
            $type = $pick($l['type'] ?? null, ['image', 'lottie', 'text', 'shape', 'card'], 'image');
            $in = $pick($l['anim_in'] ?? null, ['none', 'fade', 'slide_left', 'slide_right', 'slide_up', 'slide_down', 'zoom', 'bounce', 'rotate', 'flip', 'drop', 'blur_in', 'swing', 'wipe'], 'none');
            $loop = $pick($l['anim_loop'] ?? null, ['none', 'float', 'pulse', 'wiggle', 'sway', 'shimmer', 'spin', 'bounce', 'heartbeat', 'tada', 'blink', 'glow', 'rubber'], 'none');
            $inMs = (int) $num($l['anim_in_ms'] ?? null, 600, 100, 5000);
            $delay = (int) $num($l['anim_delay_ms'] ?? null, 0, 0, 10000);
            if (! empty($l['anim_after_prev'])) {
                $delay = $prevEnd;
            }
            $prevEnd = $in !== 'none' ? $delay + $inMs : $prevEnd;
            $rtype = $pick($l['redirect_type'] ?? null, ['category', 'product', 'store', 'link', 'none'], 'none');
            $rid = (int) ($l['redirect_id'] ?? 0);
            $layer = [
                'id' => (string) ($l['id'] ?? 'l-' . ($i + 1)),
                'type' => $type,
                'media' => $url($l['media'] ?? null),
                'fit' => $pick($l['fit'] ?? null, ['contain', 'cover', 'fill'], 'contain'),
                'text' => mb_substr((string) ($l['text'] ?? ''), 0, 160),
                'font_size' => $num($l['font_size'] ?? null, 18, 8, 80),
                'font_weight' => in_array((int) ($l['font_weight'] ?? 800), [400, 500, 600, 700, 800, 900], true) ? (int) ($l['font_weight'] ?? 800) : 800,
                'color' => $l['color'] ?? '#FFFFFF',
                'align' => $pick($l['align'] ?? null, ['left', 'center', 'right'], 'center'),
                'shape' => $pick($l['shape'] ?? null, ['rect', 'pill', 'circle'], 'rect'),
                'fill' => $l['fill'] ?? '#FFFFFF',
                'border_color' => $l['border_color'] ?? '',
                'border_width' => $num($l['border_width'] ?? null, 0, 0, 12),
                'radius' => $num($l['radius'] ?? null, 12, 0, 80),
                // text style (pre-made styles fill these) and layer effects
                'stroke_color' => $col($l['stroke_color'] ?? null),
                'stroke_width' => $num($l['stroke_width'] ?? null, 0, 0, 12),
                'shadow_color' => $col($l['shadow_color'] ?? null),
                'shadow_blur' => $num($l['shadow_blur'] ?? null, 0, 0, 40),
                'shadow_x' => $num($l['shadow_x'] ?? null, 0, -30, 30),
                'shadow_y' => $num($l['shadow_y'] ?? null, 0, -30, 30),
                'glow_color' => $col($l['glow_color'] ?? null),
                'glow_blur' => $num($l['glow_blur'] ?? null, 0, 0, 40),
                'grad_from' => $col($l['grad_from'] ?? null),
                'grad_to' => $col($l['grad_to'] ?? null),
                'text_bg' => $col($l['text_bg'] ?? null),
                'text_bg_radius' => $num($l['text_bg_radius'] ?? null, 0, 0, 60),
                'letter_spacing' => $num($l['letter_spacing'] ?? null, 0, -2, 20),
                'uppercase' => ! empty($l['uppercase']),
                'italic' => ! empty($l['italic']),
                'fx_shadow_color' => $col($l['fx_shadow_color'] ?? null),
                'fx_shadow_blur' => $num($l['fx_shadow_blur'] ?? null, 0, 0, 40),
                'fx_shadow_x' => $num($l['fx_shadow_x'] ?? null, 0, -40, 40),
                'fx_shadow_y' => $num($l['fx_shadow_y'] ?? null, 0, -40, 40),
                'fx_glow_color' => $col($l['fx_glow_color'] ?? null),
                'fx_glow_blur' => $num($l['fx_glow_blur'] ?? null, 0, 0, 40),
                'fx_blur' => $num($l['fx_blur'] ?? null, 0, 0, 20),
                'title' => mb_substr((string) ($l['title'] ?? ''), 0, 40),
                'pill' => mb_substr((string) ($l['pill'] ?? ''), 0, 24),
                'x_percent' => $num($l['x'] ?? null, 10, -50, 150),
                'y_percent' => $num($l['y'] ?? null, 10, -50, 150),
                'width_percent' => $num($l['w'] ?? null, 30, 2, 200),
                'height_percent' => $num($l['h'] ?? null, 30, 2, 200),
                'rotation' => $num($l['rotation'] ?? null, 0, -360, 360),
                'opacity' => $num($l['opacity'] ?? null, 100, 0, 100),
                'anim_in' => $in,
                'anim_in_ms' => $inMs,
                'anim_delay_ms' => $delay,
                'anim_loop' => $loop,
                'anim_loop_ms' => (int) $num($l['anim_loop_ms'] ?? null, 2200, 400, 10000),
                'easing' => $pick($l['easing'] ?? null, ['smooth', 'bounce', 'linear'], 'smooth'),
                'redirect_type' => $rtype === 'link' ? (! empty($l['link']) ? 'link' : 'none') : ($rid > 0 ? $rtype : 'none'),
                'redirect_id' => $rid ?: null,
                'redirect_name' => (string) ($l['title'] ?? $l['text'] ?? ''),
                'link' => $rtype === 'link' && ! empty($l['link']) ? $l['link'] : null,
            ];
            if ($rtype === 'product' && $rid > 0) {
                $layer['product'] = $this->resolveProducts('product_rail', $service, ['source' => 'manual', 'manual_product_ids' => [$rid]], 1, null)[0] ?? null;
            }
            $out[] = $layer;
        }

        return $out;
    }

    /** Hero picture with cards on it; each card opens a category, a product, a store or nothing. */
    private function resolveHeroCards(string $service, array $cfg): array
    {
        $cards = [];
        $prevEnd = 0;
        foreach (array_slice((array) ($cfg['cards'] ?? []), 0, 12) as $i => $c) {
            $c = (array) $c;
            $img = $c['image'] ?? null;
            $title = trim((string) ($c['title'] ?? ''));
            if (! $img && $title === '') {
                continue;
            }
            $type = in_array($__v = $c['redirect_type'] ?? 'none', ['category', 'product', 'store', 'link', 'none'], true) ? $__v : 'none';
            $rid = (int) ($c['redirect_id'] ?? 0);
            $card = [
                'id' => (string) ($c['id'] ?? 'card-' . ($i + 1)),
                'image' => $img ? (preg_match('#^https?://#', (string) $img) ? $img : MediaStorage::url((string) $img)) : null,
                'title' => $title,
                'pill' => trim((string) ($c['pill'] ?? '')),
                'redirect_type' => $type === 'link' ? (! empty($c['link']) ? 'link' : 'none') : ($rid > 0 ? $type : 'none'),
                'redirect_id' => $rid ?: null,
                'redirect_name' => $title,
                'link' => $type === 'link' && ! empty($c['link']) ? $c['link'] : null,
            ];
            // Optional animation: entrance (once) and loop, like the Hero Canvas layers.
            $in = in_array($__a = $c['anim_in'] ?? 'none', ['none', 'fade', 'slide_left', 'slide_right', 'slide_up', 'slide_down', 'zoom', 'bounce', 'rotate', 'flip', 'drop', 'blur_in', 'swing', 'wipe'], true) ? $__a : 'none';
            $loop = in_array($__a = $c['anim_loop'] ?? 'none', ['none', 'float', 'pulse', 'wiggle', 'sway', 'shimmer', 'spin', 'bounce', 'heartbeat', 'tada', 'blink', 'glow', 'rubber'], true) ? $__a : 'none';
            $inMs = (int) max(100, min(5000, (float) ($c['anim_in_ms'] ?? 600)));
            $delay = (int) max(0, min(10000, (float) ($c['anim_delay_ms'] ?? 0)));
            if (! empty($c['anim_after_prev'])) {
                $delay = $prevEnd;
            }
            if ($in !== 'none') {
                $prevEnd = $delay + $inMs;
            }
            $card += [
                'anim_in' => $in, 'anim_in_ms' => $inMs, 'anim_delay_ms' => $delay,
                'anim_loop' => $loop, 'anim_loop_ms' => (int) max(400, min(10000, (float) ($c['anim_loop_ms'] ?? 2200))),
                'easing' => in_array($__a = $c['easing'] ?? 'smooth', ['smooth', 'bounce', 'linear'], true) ? $__a : 'smooth',
            ];
            // Free-style placement on the hero picture, as percentages of its width / height.
            foreach (['x_percent', 'y_percent', 'width_percent', 'height_percent'] as $g) {
                if (isset($c[$g]) && $c[$g] !== '' && is_numeric($c[$g])) {
                    $card[$g] = round(max(0, min(100, (float) $c[$g])), 2);
                }
            }
            if ($type === 'product' && $rid > 0) {
                $card['product'] = $this->resolveProducts('product_rail', $service, ['source' => 'manual', 'manual_product_ids' => [$rid]], 1, null)[0] ?? null;
            }
            $cards[] = $card;
        }

        return $cards;
    }

    private function resolveFoodCuisineCategories(int $limit): array
    {
        $cuisines = Cuisine::query()
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('name')
            ->limit($limit)
            ->get();

        $mappedByCuisine = GlobalMenuCategory::query()
            ->where('service_type', 'food')
            ->where('is_active', true)
            ->whereNotNull('cuisine_id')
            ->get()
            ->keyBy('cuisine_id');

        return $cuisines->map(function (Cuisine $c) use ($mappedByCuisine) {
            $cat = $mappedByCuisine->get($c->id);
            $img = $cat?->image ?: $c->image;

            return [
                'id' => $cat?->id ?? $c->id,
                'cuisine_id' => $c->id,
                'name' => $cat?->name ?: $c->name,
                'service_type' => 'food',
                'image' => $img ? MediaStorage::url($img) : null,
                'description' => $cat?->description ?: ($c->description ?? ''),
            ];
        })->values()->all();
    }

    /**
     * Returns [restaurant_id => distance_km] for stores within delivery radius of (lat, lng).
     * Returns null when no coordinates are supplied so callers fall back to unfiltered active stores.
     */
    private function nearbyRestaurantDistances(string $service, ?float $lat, ?float $lng, float $radiusKm): ?array
    {
        if ($lat === null || $lng === null || ! in_array($service, ['grocery', 'food', 'pharmacy'], true)) {
            return null;
        }

        $stores = Restaurant::query()
            ->where('is_verified', true)
            ->when($service === 'food', fn ($q) => $q->where(fn ($sq) => $sq->where('service_type', 'food')->orWhereNull('service_type')))
            ->when($service !== 'food', fn ($q) => $q->where('service_type', $service))
            ->get(['id', 'latitude', 'longitude', 'delivery_radius']);

        $distances = [];
        foreach ($stores as $store) {
            if ($store->latitude === null || $store->longitude === null) {
                continue;
            }
            $dist = $this->haversineKm($lat, $lng, (float) $store->latitude, (float) $store->longitude);
            $storeRadius = (float) ($store->delivery_radius ?: 0);
            $maxAllowed = $storeRadius > 0 ? min($radiusKm, $storeRadius) : $radiusKm;
            if ($dist <= $maxAllowed) {
                $distances[$store->id] = $dist;
            }
        }

        return $distances;
    }

    /** @return array<int,int> */
    private function matchingDeliveryAreaIds(?float $lat, ?float $lng): array
    {
        if ($lat === null || $lng === null) {
            return [];
        }

        return DeliveryArea::active()
            ->get(['id', 'area_type', 'latitude', 'longitude', 'radius_km', 'polygon_coordinates'])
            ->filter(fn (DeliveryArea $a) => $a->containsPoint($lat, $lng))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    private function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}
