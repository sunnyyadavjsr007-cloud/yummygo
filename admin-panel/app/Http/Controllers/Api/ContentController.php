<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Cuisine;
use App\Models\GlobalMenuCategory;
use App\Models\DeliveryArea;
use App\Models\Faq;
use App\Models\MenuItem;
use App\Models\MasterMenuItem;
use App\Models\Order;
use App\Models\Service;
use App\Services\HomeSectionService;
use App\Services\MediaStorage;
use App\Services\PromotionEngineService;
use Illuminate\Http\Request;

class ContentController extends Controller
{
    public function homeSections(Request $request, HomeSectionService $homeSectionService)
    {
        try {
            $latitude = $request->filled('lat') ? (float) $request->input('lat') : null;
            $longitude = $request->filled('lng') ? (float) $request->input('lng') : null;
            $radius = $request->filled('radius') ? (float) $request->input('radius') : 15.0;
            // Restaurant and menu discovery is always scoped to what can
            // actually deliver to the customer's selected coordinates.
            $deliveryZoneOnly = true;
            $serviceType = (string) $request->input('service_type', $request->input('service', 'grocery'));
            $serviceType = Service::query()->where('slug', $serviceType)->exists() ? $serviceType : 'grocery';
            $categoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;

            $sections = $homeSectionService
                ->publicSections($latitude, $longitude, $radius, $deliveryZoneOnly, $serviceType, categoryId: $categoryId)
                ->map(function (array $section) use ($serviceType) {
                return [
                    'token' => $section['token'],
                    'service_type' => $serviceType,
                    'type' => $section['type'],
                    'title' => $section['title'] ?? null,
                    'subtitle' => $section['subtitle'] ?? null,
                    'enabled' => (bool) ($section['enabled'] ?? true),
                    'style' => $section['style'] ?? null,
                    'configuration' => $section['configuration'] ?? null,
                    'client_feed' => (bool) ($section['client_feed'] ?? false),
                    'strict_items' => (bool) ($section['strict_items'] ?? false),
                    'items' => collect($section['items'] ?? [])->map(function ($item) use ($section, $serviceType) {
                        return match ($section['type']) {
                            'banner_carousel' => [
                                'id' => data_get($item, 'id'),
                                'title' => data_get($item, 'title'),
                                'description' => data_get($item, 'description', data_get($item, 'subtitle')),
                                'image' => $this->resolveImageUrl(data_get($item, 'image')),
                                'image_url' => $this->resolveImageUrl(data_get($item, 'image')),
                                'lottie_url' => $this->bannerMediaType(data_get($item, 'image')) === 'lottie' ? $this->resolveImageUrl(data_get($item, 'image')) : null,
                                'media_type' => $this->bannerMediaType(data_get($item, 'image')),
                                'link' => data_get($item, 'link'),
                                'banner_type' => data_get($item, 'banner_type', 'home'),
                                'banner_placement' => data_get($item, 'banner_placement', 'banner_carousel'),
                                'display_platform' => data_get($item, 'display_platform', 'both'),
                                'service_type' => data_get($item, 'service_type', $serviceType),
                                'layout_mode' => data_get($item, 'layout_mode', 'text_image'),
                                'image_ratio' => (int) data_get($item, 'image_ratio', 46),
                                'banner_opacity' => (int) data_get($item, 'banner_opacity', 100),
                                'redirect_type' => data_get($item, 'redirect_type'),
                                'redirect_category_id' => data_get($item, 'redirect_category_id'),
                                'redirect_restaurant_id' => data_get($item, 'redirect_restaurant_id'),
                                'redirect_menu_item_id' => data_get($item, 'redirect_menu_item_id'),
                                'redirect' => $item instanceof Banner ? $this->bannerRedirectPayload($item) : data_get($item, 'redirect'),
                            ],
                            'categories', 'cuisine_grid' => $this->categoryPayload($item, $serviceType),
                            default => $item,
                        };
                    })->values()->all(),
                ];})->values();

            $sections = $this->injectPlacementBannerSections($request, $sections, $serviceType);

            return response()->json([
                'success' => true,
                'data' => $sections,
            ]);
        } catch (\Exception $e) {
            \Log::error('Home sections fetch error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error fetching home sections',
                'data' => [],
            ], 500);
        }
    }

    public function banners(\Illuminate\Http\Request $request)
    {
        try {
            $banners = Banner::where('is_active', true)
                ->where('banner_type', 'home')
                ->where(fn ($query) => $query->whereNull('banner_placement')->orWhereIn('banner_placement', $this->fixedHomeBannerPlacements()))
                ->where(fn ($query) => $query->whereNull('display_platform')->orWhereIn('display_platform', ['app', 'both']))
                ->where(function ($query) use ($request) {
                    $query->whereNull('delivery_area_id');
                    $areaIds = $this->matchingDeliveryAreaIds($request);
                    if ($areaIds->isNotEmpty()) {
                        $query->orWhereIn('delivery_area_id', $areaIds);
                    }
                })
                ->when($request->filled('service_type'), function ($query) use ($request) {
                    $query->where(function ($serviceQuery) use ($request) {
                        $serviceQuery->whereNull('service_type')
                            ->orWhere('service_type', $request->string('service_type')->toString());
                    });
                })
                ->where(function ($q) {
                    $q->whereNull('start_date')
                      ->orWhere('start_date', '<=', now());
                })
                ->where(function ($q) {
                    $q->whereNull('end_date')
                      ->orWhere('end_date', '>=', now());
                })
                ->orderBy('display_order')
                ->get()
                ->map(function ($banner) {
                    return [
                        'id' => $banner->id,
                        'title' => $banner->title,
                        'description' => $banner->description,
                        'image' => MediaStorage::url($banner->image),
                        'image_url' => MediaStorage::url($banner->image),
                        'lottie_url' => $this->bannerMediaType($banner->image) === 'lottie' ? MediaStorage::url($banner->image) : null,
                        'media_type' => $this->bannerMediaType($banner->image),
                        'link' => $banner->link,
                        'banner_type' => $banner->banner_type ?? 'home',
                        'banner_placement' => $banner->banner_placement ?? 'home_top',
                        'display_platform' => $banner->display_platform ?? 'both',
            'target_subcategory_ids' => array_values(array_map('intval', (array) ($banner->target_subcategory_ids ?? []))),
                        'target_section_keys' => array_values(array_map('strval', (array) ($banner->target_section_keys ?? []))),
                        'service_type' => $banner->service_type,
                        'layout_mode' => $banner->layout_mode ?? 'text_image',
                        'image_ratio' => (int) ($banner->image_ratio ?? 46),
                        'banner_opacity' => (int) ($banner->banner_opacity ?? 100),
                        'redirect_type' => $banner->redirect_type,
                        'redirect_category_id' => $banner->redirect_category_id,
                        'redirect_restaurant_id' => $banner->redirect_restaurant_id,
                        'redirect_menu_item_id' => $banner->redirect_menu_item_id,
                        'redirect' => $this->bannerRedirectPayload($banner),
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => $banners,
            ]);
        } catch (\Exception $e) {
            \Log::error('Banners fetch error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error fetching banners',
                'data' => []
            ]);
        }
    }

    public function bannersByType(\Illuminate\Http\Request $request, $type)
    {
        try {
            $banners = Banner::where('banner_type', $type)
                ->when($type === 'home', fn ($query) => $query->where(fn ($placementQuery) => $placementQuery->whereNull('banner_placement')->orWhereIn('banner_placement', $this->fixedHomeBannerPlacements())))
                ->where('is_active', true)
                ->where(fn ($query) => $query->whereNull('display_platform')->orWhereIn('display_platform', ['app', 'both']))
                ->where(function ($query) use ($request) {
                    $query->whereNull('delivery_area_id');
                    $areaIds = $this->matchingDeliveryAreaIds($request);
                    if ($areaIds->isNotEmpty()) {
                        $query->orWhereIn('delivery_area_id', $areaIds);
                    }
                })
                ->when($request->filled('service_type'), function ($query) use ($request) {
                    $query->where(function ($serviceQuery) use ($request) {
                        $serviceQuery->whereNull('service_type')
                            ->orWhere('service_type', $request->string('service_type')->toString());
                    });
                })
                ->where(function ($q) {
                    $q->whereNull('start_date')
                      ->orWhere('start_date', '<=', now());
                })
                ->where(function ($q) {
                    $q->whereNull('end_date')
                      ->orWhere('end_date', '>=', now());
                })
                ->orderBy('display_order')
                ->get()
                ->map(function ($banner) {
                    return [
                        'id' => $banner->id,
                        'title' => $banner->title,
                        'description' => $banner->description,
                        'image' => MediaStorage::url($banner->image),
                        'image_url' => MediaStorage::url($banner->image),
                        'lottie_url' => $this->bannerMediaType($banner->image) === 'lottie' ? MediaStorage::url($banner->image) : null,
                        'media_type' => $this->bannerMediaType($banner->image),
                        'link' => $banner->link,
                        'banner_type' => $banner->banner_type,
                        'banner_placement' => $banner->banner_placement ?? 'home_top',
                        'display_platform' => $banner->display_platform ?? 'both',
            'target_subcategory_ids' => array_values(array_map('intval', (array) ($banner->target_subcategory_ids ?? []))),
                        'target_section_keys' => array_values(array_map('strval', (array) ($banner->target_section_keys ?? []))),
                        'service_type' => $banner->service_type,
                        'layout_mode' => $banner->layout_mode ?? 'text_image',
                        'image_ratio' => (int) ($banner->image_ratio ?? 46),
                        'banner_opacity' => (int) ($banner->banner_opacity ?? 100),
                        'redirect_type' => $banner->redirect_type,
                        'redirect_category_id' => $banner->redirect_category_id,
                        'redirect_restaurant_id' => $banner->redirect_restaurant_id,
                        'redirect_menu_item_id' => $banner->redirect_menu_item_id,
                        'redirect' => $this->bannerRedirectPayload($banner),
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => $banners,
            ]);
        } catch (\Exception $e) {
            \Log::error('Banners by type fetch error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error fetching banners',
                'data' => []
            ]);
        }
    }

    private function bannerRedirectPayload(Banner $banner): ?array
    {
        if (!$banner->redirect_type) {
            return null;
        }

        if ($banner->redirect_type === 'category' && $banner->redirect_category_id) {
            $banner->loadMissing('redirectCategory');

            return [
                'type' => 'category',
                'id' => (int) $banner->redirect_category_id,
                'name' => $banner->redirectCategory?->name,
                'restaurant_id' => $banner->redirectCategory?->restaurant_id,
            ];
        }

        if ($banner->redirect_type === 'restaurant' && $banner->redirect_restaurant_id) {
            $banner->loadMissing('redirectRestaurant');

            return [
                'type' => 'restaurant',
                'id' => (int) $banner->redirect_restaurant_id,
                'name' => $banner->redirectRestaurant?->name,
            ];
        }

        if ($banner->redirect_type === 'menu_item' && $banner->redirect_menu_item_id) {
            $banner->loadMissing('redirectMenuItem');

            return [
                'type' => 'menu_item',
                'id' => (int) $banner->redirect_menu_item_id,
                'name' => $banner->redirectMenuItem?->name,
                'restaurant_id' => $banner->redirectMenuItem?->restaurant_id,
            ];
        }

        return null;
    }

    private function matchingDeliveryAreaIds(Request $request)
    {
        if (! $request->filled('lat') || ! $request->filled('lng')) {
            return collect();
        }

        $lat = (float) $request->input('lat');
        $lng = (float) $request->input('lng');

        return DeliveryArea::active()
            ->get(['id', 'area_type', 'latitude', 'longitude', 'radius_km', 'polygon_coordinates'])
            ->filter(fn (DeliveryArea $area) => $area->containsPoint($lat, $lng))
            ->pluck('id')
            ->values();
    }

    private function injectPlacementBannerSections(Request $request, \Illuminate\Support\Collection $sections, string $serviceType): \Illuminate\Support\Collection
    {
        $beforeSectionBanners = collect($this->placementBannerItems($request, $serviceType, [
            'before_sections',
            'before_sections_and_subcategories',
        ]));
        $beforeSubcategoryBanners = collect($this->placementBannerItems($request, $serviceType, [
            'before_subcategories',
            'before_sections_and_subcategories',
        ]));

        if ($beforeSectionBanners->isEmpty() && $beforeSubcategoryBanners->isEmpty()) {
            return $sections;
        }

        return $sections
            ->flatMap(function (array $section, int $index) use ($beforeSectionBanners, $beforeSubcategoryBanners): array {
                $section = $this->attachSubcategoryPlacementBanners($section, $beforeSubcategoryBanners);
                $output = [];
                $targetedBeforeSectionBanners = $beforeSectionBanners
                    ->filter(fn (array $banner) => $this->bannerTargetsSection($banner, $section))
                    ->values();

                if ($targetedBeforeSectionBanners->isNotEmpty() && $this->shouldInjectBeforeSection($section)) {
                    $output[] = [
                        'token' => 'banner:auto:before-section:'.($section['token'] ?? $index),
                        'service_type' => $section['service_type'] ?? null,
                        'type' => 'banner_carousel',
                        'title' => '',
                        'subtitle' => null,
                        'enabled' => true,
                        'style' => null,
                        'client_feed' => false,
                        'strict_items' => true,
                        'banner_placement' => 'before_sections',
                        'hide_header' => true,
                        'target_section_token' => $section['token'] ?? null,
                        'items' => $targetedBeforeSectionBanners->values()->all(),
                    ];
                }

                $output[] = $section;

                return $output;
            })
            ->values();
    }

    private function attachSubcategoryPlacementBanners(array $section, \Illuminate\Support\Collection $banners): array
    {
        if ($banners->isEmpty()) {
            return $section;
        }

        if (! in_array((string) ($section['type'] ?? ''), ['subcategory_product_sections', 'subcategory_products', 'sub_category_products', 'subcategory_shelves'], true)) {
            return $section;
        }

        $section['items'] = collect($section['items'] ?? [])
            ->map(function ($item) use ($banners) {
                $item = is_array($item) ? $item : (array) $item;
                $matchingBanners = $banners
                    ->filter(fn (array $banner) => $this->bannerTargetsSubcategory($banner, $item))
                    ->values();

                if ($matchingBanners->isNotEmpty()) {
                    $item['banners'] = $matchingBanners->all();
                }

                return $item;
            })
            ->values()
            ->all();

        return $section;
    }

    private function bannerTargetsSection(array $banner, array $section): bool
    {
        $targetKeys = collect($banner['target_section_keys'] ?? [])
            ->map(fn ($key) => trim((string) $key))
            ->filter()
            ->values();

        if ($targetKeys->isEmpty()) {
            return false;
        }

        $candidateKeys = collect([
            data_get($section, 'token'),
            data_get($section, 'home_section_id') ? 'home_section:'.data_get($section, 'home_section_id') : null,
        ])->map(fn ($key) => trim((string) $key))->filter();

        return $candidateKeys->intersect($targetKeys)->isNotEmpty();
    }
    private function bannerTargetsSubcategory(array $banner, array $subcategory): bool
    {
        $targetIds = collect($banner['target_subcategory_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();

        if ($targetIds->isEmpty()) {
            return false;
        }

        $candidateIds = collect([
            data_get($subcategory, 'subcategory_id'),
            data_get($subcategory, 'global_subcategory_id'),
            data_get($subcategory, 'id'),
        ])->map(fn ($id) => (int) $id)->filter();

        return $candidateIds->intersect($targetIds)->isNotEmpty();
    }

    private function shouldInjectBeforeSection(array $section): bool
    {
        return ! in_array((string) ($section['type'] ?? ''), [
            'banner_carousel',
            'hero_banner',
            'banners',
            'banner_strip',
            'promotional_banners',
            'promo_banner',
            'offer_banner',
        ], true);
    }

    private function placementBannerItems(Request $request, string $serviceType, array $placements): array
    {
        return Banner::query()
            ->with(['redirectCategory', 'redirectRestaurant', 'redirectMenuItem'])
            ->where('is_active', true)
            ->where('banner_type', 'home')
            ->whereIn('banner_placement', $placements)
            ->where(fn ($query) => $query->whereNull('display_platform')->orWhereIn('display_platform', ['app', 'both']))
            ->where(function ($query) use ($request) {
                $query->whereNull('delivery_area_id');
                $areaIds = $this->matchingDeliveryAreaIds($request);
                if ($areaIds->isNotEmpty()) {
                    $query->orWhereIn('delivery_area_id', $areaIds);
                }
            })
            ->where(function ($serviceQuery) use ($serviceType) {
                $serviceQuery->whereNull('service_type')->orWhere('service_type', $serviceType);
            })
            ->where(function ($query) {
                $query->whereNull('start_date')->orWhere('start_date', '<=', now());
            })
            ->where(function ($query) {
                $query->whereNull('end_date')->orWhere('end_date', '>=', now());
            })
            ->orderBy('display_order')
            ->get()
            ->map(fn (Banner $banner) => $this->bannerPayload($banner))
            ->values()
            ->all();
    }

    private function fixedHomeBannerPlacements(): array
    {
        return ['home_top', 'promo_area', 'banner_carousel'];
    }

    private function bannerPayload(Banner $banner): array
    {
        return [
            'id' => $banner->id,
            'title' => $banner->title,
            'description' => $banner->description,
            'image' => MediaStorage::url($banner->image),
            'image_url' => MediaStorage::url($banner->image),
            'lottie_url' => $this->bannerMediaType($banner->image) === 'lottie' ? MediaStorage::url($banner->image) : null,
            'media_type' => $this->bannerMediaType($banner->image),
            'link' => $banner->link,
            'banner_type' => $banner->banner_type ?? 'home',
            'banner_placement' => $banner->banner_placement ?? 'home_top',
            'display_platform' => $banner->display_platform ?? 'both',
            'target_subcategory_ids' => array_values(array_map('intval', (array) ($banner->target_subcategory_ids ?? []))),
            'target_section_keys' => array_values(array_map('strval', (array) ($banner->target_section_keys ?? []))),
            'service_type' => $banner->service_type,
            'layout_mode' => $banner->layout_mode ?? 'text_image',
            'image_ratio' => (int) ($banner->image_ratio ?? 46),
                        'banner_opacity' => (int) ($banner->banner_opacity ?? 100),
            'redirect_type' => $banner->redirect_type,
            'redirect_category_id' => $banner->redirect_category_id,
            'redirect_restaurant_id' => $banner->redirect_restaurant_id,
            'redirect_menu_item_id' => $banner->redirect_menu_item_id,
            'redirect' => $this->bannerRedirectPayload($banner),
        ];
    }

    public function faqs(Request $request)
    {
        try {
            $perPage = (int) $request->input('per_page', 10);
            $perPage = $perPage > 0 && $perPage <= 100 ? $perPage : 10;

            $faqs = Faq::query()
                ->active()
                ->when($request->filled('search'), function ($query) use ($request) {
                    $search = $request->string('search')->toString();
                    $query->where(function ($q) use ($search) {
                        $q->where('question', 'like', "%{$search}%")
                            ->orWhere('answer', 'like', "%{$search}%");
                    });
                })
                ->when($request->filled('category'), function ($query) use ($request) {
                    $query->where('category', $request->string('category')->toString());
                })
                ->ordered()
                ->paginate($perPage)
                ->through(fn (Faq $faq) => [
                    'id' => $faq->id,
                    'question' => $faq->question,
                    'answer' => $faq->answer,
                    'category' => $faq->category,
                    'status' => $faq->status,
                    'created_at' => $faq->created_at,
                    'updated_at' => $faq->updated_at,
                ]);

            return response()->json([
                'success' => true,
                'data' => $faqs,
            ]);
        } catch (\Exception $e) {
            \Log::error('FAQs fetch error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error fetching FAQs',
                'data' => ['current_page' => 1, 'data' => [], 'per_page' => 10, 'total' => 0],
            ], 500);
        }
    }

    public function popularCuisines()
    {
        try {
            $cuisines = Cuisine::where('is_active', true)
                ->orderBy('popular', 'desc')
                ->orderBy('display_order', 'asc')
                ->orderBy('name', 'asc')
                ->get(['id', 'name', 'icon', 'description', 'image', 'slug'])
                ->map(function ($cuisine) {
                    $image = $this->resolveImageUrl($cuisine->image);

                    return [
                        'id' => $cuisine->id,
                        'name' => $cuisine->name,
                        'slug' => $cuisine->slug,
                        'description' => $cuisine->description,
                        'icon' => $cuisine->icon,
                        'image' => $image,
                        'image_url' => $image,
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => $cuisines,
            ]);
        } catch (\Exception $e) {
            \Log::error('Popular cuisines fetch error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error fetching cuisines',
                'data' => []
            ]);
        }
    }

    public function popularBrands(Request $request)
    {
        try {
            $service = $request->filled('service_type') ? $request->string('service_type')->toString() : null;
            $brands = Brand::where('is_active', true)
                // With a service given, list only brands that really have orderable products there
                // (a brand with no products in this service would open an empty page).
                ->when($service, fn ($q) => $q->whereHas('menuItems', fn ($m) => $m
                    ->where('is_available', true)
                    ->where(fn ($a) => $a->whereNull('approval_status')->orWhere('approval_status', 'approved'))
                    ->whereHas('restaurant', fn ($r) => $r->where('service_type', $service)->where('is_verified', true))))
                ->orderBy('display_order', 'asc')
                ->orderBy('name', 'asc')
                ->get(['id', 'name', 'slug', 'image'])
                ->map(function ($brand) {
                    $image = $this->resolveImageUrl($brand->image);

                    return [
                        'id' => $brand->id,
                        'name' => $brand->name,
                        'slug' => $brand->slug,
                        'image' => $image,
                        'image_url' => $image,
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => $brands,
            ]);
        } catch (\Exception $e) {
            \Log::error('Popular brands fetch error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error fetching brands',
                'data' => [],
            ]);
        }
    }

    private function categoryPayload($item, string $serviceType = 'food'): array
    {
        $image = $this->resolveImageUrl(data_get($item, 'image'));
        $cardBackgroundImage = $this->resolveImageUrl(data_get($item, 'card_background_image'));

        return [
            'id' => data_get($item, 'id'),
            'name' => data_get($item, 'name'),
            'service_type' => data_get($item, 'service_type', $serviceType),
            'slug' => data_get($item, 'slug'),
            'description' => data_get($item, 'description'),
            'icon' => data_get($item, 'icon'),
            'image' => $image,
            'image_url' => $image,
            'card_background_color' => data_get($item, 'card_background_color'),
            'card_background_image' => $cardBackgroundImage,
            'card_background_image_url' => $cardBackgroundImage,
        ];
    }

    private function resolveImageUrl(?string $image): ?string
    {
        if (! $image) {
            return null;
        }

        return str_starts_with($image, 'http://') || str_starts_with($image, 'https://')
            ? $image
            : MediaStorage::url($image);
    }

    public function activeOffers(Request $request, PromotionEngineService $promotionEngine)
    {
        try {
            try {
                $engineOffers = $promotionEngine->activeOfferPayloads([
                    'limit' => 10,
                    'user_id' => $request->user()?->id,
                    'platform' => 'customer_app',
                ]);
            } catch (\Throwable $exception) {
                \Log::warning('Promotion engine active offers failed: ' . $exception->getMessage());
                $engineOffers = collect();
            }

            $combined = $engineOffers
                ->where(fn ($offer) => ($offer['source_type'] ?? 'promotion') === 'promotion')
                ->unique(fn ($offer) => $offer['display_id'] ?? (($offer['source_type'] ?? 'promotion') . ':' . ($offer['id'] ?? '0')))
                ->take(10)
                ->values();

            return response()->json([
                'success' => true,
                'data' => $combined,
            ]);
        } catch (\Exception $e) {
            \Log::error('Active offers fetch error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error fetching offers',
                'data' => []
            ]);
        }
    }

    private function bannerMediaType(?string $path): string
    {
        return str_ends_with(strtolower((string) $path), '.json') ? 'lottie' : 'image';
    }

    /**
     * "Order again" feed: the signed-in customer's previously ordered products
     * for a service, grouped into category bundles. Real order history only.
     */
    public function orderAgain(Request $request)
    {
        $user = $request->user();
        if ($user === null) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $serviceType = $request->string('service_type', 'grocery')->toString() ?: 'grocery';
        $limit = max(1, min(12, (int) $request->input('limit', 6)));

        $orders = Order::query()
            ->where('customer_id', $user->id)
            ->where('service_type', $serviceType)
            ->whereNotIn('status', ['cancelled', 'rejected', 'failed'])
            ->latest('id')
            ->limit(40)
            ->get(['id', 'items']);

        // menu_item_id => ['count' => n, 'name', 'image', 'category_id', 'category']
        $products = [];
        foreach ($orders as $order) {
            foreach ((array) ($order->items ?? []) as $line) {
                $menuItemId = (int) ($line['menu_item_id'] ?? $line['id'] ?? 0);
                if ($menuItemId <= 0) {
                    continue;
                }
                $qty = max(1, (int) ($line['quantity'] ?? 1));
                if (! isset($products[$menuItemId])) {
                    $products[$menuItemId] = [
                        'count' => 0,
                        'name' => (string) ($line['name'] ?? ''),
                        'image' => $line['image_url'] ?? $line['image'] ?? null,
                        'category_id' => (int) ($line['category_id'] ?? 0),
                        'category' => (string) ($line['category_name'] ?? 'Groceries'),
                    ];
                }
                $products[$menuItemId]['count'] += $qty;
            }
        }

        if (empty($products)) {
            return response()->json(['success' => true, 'data' => []]);
        }

        // Backfill missing images / category from the live catalog.
        $needsHydration = collect($products)
            ->filter(fn ($p) => empty($p['image']) || empty($p['category_id']))
            ->keys()
            ->all();
        if (! empty($needsHydration)) {
            MenuItem::query()->with('category')->whereIn('id', $needsHydration)->get()
                ->each(function ($mi) use (&$products) {
                    $products[$mi->id]['image'] = $products[$mi->id]['image'] ?: $mi->image_url;
                    if (empty($products[$mi->id]['category_id'])) {
                        $products[$mi->id]['category_id'] = (int) ($mi->category_id ?? 0);
                        $products[$mi->id]['category'] = $mi->category?->name ?: $products[$mi->id]['category'];
                    }
                });
        }

        $bundles = collect($products)
            ->groupBy(fn ($p) => $p['category'] ?: 'Groceries')
            ->map(function ($group, $category) {
                $sorted = $group->sortByDesc('count')->values();
                $images = $sorted->pluck('image')->filter()->map(fn ($u) => MediaStorage::url($u))->filter()->take(4)->values();

                return [
                    'title' => $category,
                    'category_id' => (int) ($sorted->first()['category_id'] ?? 0),
                    'remaining' => max(0, $sorted->count() - 3),
                    'product_count' => $sorted->count(),
                    'images' => $images->all(),
                ];
            })
            ->filter(fn ($b) => ! empty($b['images']))
            ->sortByDesc('product_count')
            ->take($limit)
            ->values();

        return response()->json(['success' => true, 'data' => $bundles->all()]);
    }

    public function filteredProducts(Request $request)
    {
        try {
            $serviceType = (string) $request->input('service_type', $request->input('service', 'grocery'));
            $serviceType = Service::query()->where('slug', $serviceType)->exists() ? $serviceType : 'grocery';
            $minPrice = $request->filled('min_price') ? (float) $request->input('min_price') : null;
            $maxPrice = $request->filled('max_price') ? (float) $request->input('max_price') : null;
            $minDiscount = $request->filled('min_discount') ? (float) $request->input('min_discount') : null;
            $categoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;
            $sortBy = $request->string('sort_by', 'popular')->toString();
            $page = max(1, (int) $request->input('page', 1));
            $limit = max(1, min(50, (int) $request->input('limit', 24)));

            $lat = $request->filled('lat') ? (float) $request->input('lat') : null;
            $lng = $request->filled('lng') ? (float) $request->input('lng') : null;
            $radius = max(1.0, min(100.0, (float) $request->input('radius', 15.0)));

            // A customer outside every delivery area is shown nothing.
            if ($lat !== null && $lng !== null && DeliveryArea::active()->exists() && $this->matchingDeliveryAreaIds($request)->isEmpty()) {
                return response()->json(['success' => true, 'data' => ['products' => [], 'total' => 0, 'page' => $page, 'limit' => $limit, 'service_type' => $serviceType]]);
            }

            // Driver-independent geo filter (SQLite has no acos(); MySQL's acos() returns NULL when
            // float drift pushes its argument above 1, which dropped stores at the user's exact location).
            $nearbyStoreIds = null;
            if ($lat !== null && $lng !== null) {
                $nearbyStoreIds = \App\Models\Restaurant::query()
                    ->where('service_type', $serviceType)
                    ->where('is_verified', true)
                    ->whereNotNull('latitude')
                    ->whereNotNull('longitude')
                    ->get(['id', 'latitude', 'longitude', 'delivery_radius'])
                    ->filter(function ($store) use ($lat, $lng, $radius) {
                        $dLat = deg2rad((float) $store->latitude - $lat);
                        $dLng = deg2rad((float) $store->longitude - $lng);
                        $h = sin($dLat / 2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad((float) $store->latitude)) * sin($dLng / 2) ** 2;
                        $km = 6371.0 * 2 * atan2(sqrt($h), sqrt(max(0.0, 1 - $h)));
                        $storeRadius = (float) ($store->delivery_radius ?: 0);

                        return $km <= ($storeRadius > 0 ? min($radius, $storeRadius) : $radius);
                    })
                    ->pluck('id')
                    ->all();
            }

            $query = MenuItem::query()
                ->whereHas('restaurant', function ($restaurantQuery) use ($serviceType, $nearbyStoreIds) {
                    $restaurantQuery->where('service_type', $serviceType)->where('is_verified', true);
                    if ($nearbyStoreIds !== null) {
                        $restaurantQuery->whereIn('id', $nearbyStoreIds ?: [-1]);
                    }
                })
                ->where('is_available', true)
                ->where(function ($q) {
                    $q->where('track_inventory', false)
                        ->orWhereNull('track_inventory')
                        ->orWhere('stock_quantity', '>', 0);
                })
                ->where(function ($b) {
                    $b->whereNull('approval_status')->orWhere('approval_status', 'approved');
                })
                ->with(['restaurant', 'brand', 'category', 'masterMenuItem']);

            // Search box on the catalogue pages: product, brand or category name.
            if ($request->filled('q')) {
                $term = trim($request->string('q')->toString());
                $query->where(function ($w) use ($term) {
                    $w->where('name', 'like', "%{$term}%")
                        ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', "%{$term}%"))
                        ->orWhereHas('category', fn ($c) => $c->where('name', 'like', "%{$term}%"));
                });
            }

            // Shop by brand: only that brand's products (the app sends brand_id when a brand is chosen).
            if ($request->filled('brand_id')) {
                $query->where('brand_id', (int) $request->input('brand_id'));
            }

            if ($categoryId !== null && $categoryId > 0) {
                $selectedCategory = GlobalMenuCategory::query()->where('service_type', $serviceType)->find($categoryId);
                if ($selectedCategory) {
                    $rootId = $selectedCategory->parent_id ?: $selectedCategory->id;
                    $includeRootProducts = ! $selectedCategory->parent_id;
                    $subcategoryIds = $selectedCategory->parent_id
                        ? [$selectedCategory->id]
                        : $selectedCategory->children()->pluck('id')->all();
                    $query->where(function ($cq) use ($rootId, $subcategoryIds, $includeRootProducts) {
                        $cq->whereHas('category', function ($c) use ($rootId, $subcategoryIds, $includeRootProducts) {
                            $c->where('global_category_id', $rootId)
                                ->where(function ($mapped) use ($subcategoryIds, $includeRootProducts) {
                                    if ($subcategoryIds) $mapped->whereIn('global_subcategory_id', $subcategoryIds);
                                    else $mapped->whereNull('global_subcategory_id');
                                    if ($includeRootProducts && $subcategoryIds) $mapped->orWhereNull('global_subcategory_id');
                                });
                        })->orWhereHas('masterMenuItem', function ($m) use ($rootId, $subcategoryIds, $includeRootProducts) {
                            $m->where('global_category_id', $rootId)
                                ->where(function ($mapped) use ($subcategoryIds, $includeRootProducts) {
                                    if ($subcategoryIds) $mapped->whereIn('global_subcategory_id', $subcategoryIds);
                                    else $mapped->whereNull('global_subcategory_id');
                                    if ($includeRootProducts && $subcategoryIds) $mapped->orWhereNull('global_subcategory_id');
                                });
                        });
                    });
                } else {
                    // Legacy store-local category IDs remain usable only when no global category
                    // exists in the active service, avoiding numeric ID collisions.
                    $query->where('category_id', $categoryId);
                }
            }

            if ($minPrice !== null && $minPrice > 0) {
                $query->where(function ($q) use ($minPrice) {
                    $q->where(function ($sub) use ($minPrice) {
                        $sub->whereNotNull('discounted_price')->where('discounted_price', '>', 0)->where('discounted_price', '>=', $minPrice);
                    })->orWhere(function ($sub) use ($minPrice) {
                        $sub->where(fn ($n) => $n->whereNull('discounted_price')->orWhere('discounted_price', 0))->where('price', '>=', $minPrice);
                    });
                });
            }

            if ($maxPrice !== null && $maxPrice > 0) {
                $query->where(function ($q) use ($maxPrice) {
                    $q->where(function ($sub) use ($maxPrice) {
                        $sub->whereNotNull('discounted_price')->where('discounted_price', '>', 0)->where('discounted_price', '<=', $maxPrice);
                    })->orWhere(function ($sub) use ($maxPrice) {
                        $sub->where(fn ($n) => $n->whereNull('discounted_price')->orWhere('discounted_price', 0))->where('price', '<=', $maxPrice);
                    });
                });
            }

            if ($minDiscount !== null && $minDiscount > 0) {
                $query->whereNotNull('discounted_price')
                    ->where('discounted_price', '>', 0)
                    ->whereRaw('price > discounted_price')
                    ->whereRaw('((price - discounted_price) / price) * 100 >= ?', [$minDiscount]);
            }

            $promoId = $request->input('promo_id') ?? $request->input('home_promo_id');
            $promoTitle = null;

            if ($promoId) {
                if (is_numeric($promoId)) {
                    $homePromo = \App\Models\HomePromo::find($promoId);
                    if ($homePromo) {
                        $promoTitle = $homePromo->name;
                        $menuItemIds = array_filter(array_map('intval', (array) ($homePromo->menu_item_ids ?? [])));
                        $catIds = array_filter(array_map('intval', (array) ($homePromo->category_ids ?? [])));

                        if (! empty($menuItemIds) && ! empty($catIds)) {
                            $query->where(function ($q) use ($menuItemIds, $catIds) {
                                $q->whereIn('master_menu_item_id', $menuItemIds)
                                  ->orWhereIn('id', $menuItemIds)
                                  ->orWhereIn('category_id', $catIds);
                            });
                        } elseif (! empty($menuItemIds)) {
                            $query->where(function ($q) use ($menuItemIds) {
                                $q->whereIn('master_menu_item_id', $menuItemIds)
                                  ->orWhereIn('id', $menuItemIds);
                            });
                        } elseif (! empty($catIds)) {
                            $query->whereIn('category_id', $catIds);
                        }
                    } else {
                        $promotion = \App\Models\Promotion::find($promoId);
                        if ($promotion) {
                            $promoTitle = $promotion->title;
                            $targets = (array) ($promotion->targets ?? []);
                            $pItemIds = array_filter(array_map('intval', (array) ($targets['menu_item_ids'] ?? [])));
                            $pCatIds = array_filter(array_map('intval', (array) ($targets['category_ids'] ?? [])));
                            if (! empty($pItemIds)) {
                                $query->whereIn('id', $pItemIds);
                            } elseif (! empty($pCatIds)) {
                                $query->whereIn('category_id', $pCatIds);
                            }
                        }
                    }
                } elseif (str_starts_with((string) $promoId, 'promo_')) {
                    $pId = (int) str_replace('promo_', '', $promoId);
                    $promotion = \App\Models\Promotion::find($pId);
                    if ($promotion) {
                        $promoTitle = $promotion->title;
                        $targets = (array) ($promotion->targets ?? []);
                        $pItemIds = array_filter(array_map('intval', (array) ($targets['menu_item_ids'] ?? [])));
                        $pCatIds = array_filter(array_map('intval', (array) ($targets['category_ids'] ?? [])));
                        if (! empty($pItemIds)) {
                            $query->whereIn('id', $pItemIds);
                        } elseif (! empty($pCatIds)) {
                            $query->whereIn('category_id', $pCatIds);
                        }
                    }
                }
            }

            match ($sortBy) {
                'price_asc' => $query->orderByRaw('COALESCE(NULLIF(discounted_price, 0), price) ASC'),
                'price_desc' => $query->orderByRaw('COALESCE(NULLIF(discounted_price, 0), price) DESC'),
                'discount_desc' => $query->orderByRaw('CASE WHEN price > 0 AND discounted_price > 0 AND price > discounted_price THEN ((price - discounted_price) / price) ELSE 0 END DESC'),
                default => $query->orderByDesc('total_orders')->orderByDesc('rating')->orderByDesc('is_bestseller'),
            };

            $total = $query->count();
            $items = $query->forPage($page, $limit)->get();

            $formatted = $items->map(function (MenuItem $item) {
                $price = (float) $item->price;
                $discountedPrice = $item->discounted_price !== null ? (float) $item->discounted_price : null;
                $hasDiscount = $discountedPrice !== null && $discountedPrice > 0 && $discountedPrice < $price;
                $effectivePrice = $hasDiscount ? $discountedPrice : $price;
                $originalPrice = $hasDiscount ? $price : null;
                $saveAmount = $hasDiscount ? round($price - $discountedPrice, 2) : 0.0;
                $discountPercentage = ($hasDiscount && $price > 0) ? (int) round((($price - $discountedPrice) / $price) * 100) : 0;
                $primaryImage = $this->resolveImageUrl($item->image);

                return [
                    'id' => $item->id,
                    'menu_item_id' => $item->id,
                    'master_menu_item_id' => $item->master_menu_item_id,
                    'name' => $item->name,
                    'description' => $item->description,
                    'image' => $primaryImage,
                    'image_url' => $primaryImage,
                    'price' => $price,
                    'discounted_price' => $discountedPrice,
                    'effective_price' => $effectivePrice,
                    'original_price' => $originalPrice,
                    'save_amount' => $saveAmount,
                    'discount_percentage' => $discountPercentage,
                    'restaurant_id' => $item->restaurant_id,
                    'restaurant_name' => $item->restaurant?->name ?? 'Store',
                    'brand_id' => $item->brand_id,
                    'brand_name' => $item->brand?->name,
                    'category_id' => $item->category_id,
                    'category_name' => $item->category?->name,
                    'is_veg' => (bool) $item->is_veg,
                    'food_type' => $item->food_type,
                    'rating' => $item->rating !== null ? (float) $item->rating : null,
                    'total_orders' => (int) ($item->total_orders ?? 0),
                    'is_available' => (bool) $item->is_available,
                    'stock_quantity' => $item->stock_quantity,
                    'in_stock' => $item->hasInventoryAvailable(),
                    'custom_fields' => $item->custom_fields ?? [],
                    'unit' => data_get($item->custom_fields, 'unit') ?? data_get($item->custom_fields, 'weight') ?? data_get($item->custom_fields, 'pack_size'),
                    'variants' => $item->variants ?? [],
                    'color_variants' => collect($item->color_variants ?? [])
                        ->map(function ($variant) {
                            if (! is_array($variant)) {
                                return null;
                            }

                            return [
                                'name' => $variant['name'] ?? '',
                                'hex' => $variant['hex'] ?? null,
                                'image' => isset($variant['image']) ? $this->resolveImageUrl($variant['image']) : null,
                                'image_url' => isset($variant['image']) ? $this->resolveImageUrl($variant['image']) : null,
                                'price_mode' => $variant['price_mode'] ?? 'same',
                                'price' => isset($variant['price']) ? (float) $variant['price'] : null,
                                'is_available' => (bool) ($variant['is_available'] ?? true),
                            ];
                        })
                        ->filter()
                        ->values()
                        ->all(),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'products' => $formatted,
                    'total' => $total,
                    'page' => $page,
                    'limit' => $limit,
                    'service_type' => $serviceType,
                ],
            ]);
        } catch (\Throwable $e) {
            \Log::error('filteredProducts error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error retrieving filtered products: ' . $e->getMessage(),
                'data' => ['products' => [], 'total' => 0],
            ], 500);
        }
    }
}
