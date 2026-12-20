<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MenuItemResource;
use App\Models\GlobalMenuCategory;
use App\Models\MasterMenuItem;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\Service;
use App\Services\MediaStorage;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PublicMenuDataController extends Controller
{
    public function index(Request $request)
    {
        $serviceType = $this->normalizeServiceType(
            (string) $request->input('service_type', $request->input('service', 'food'))
        );
        $limit = min(max((int) $request->input('limit', 100), 1), 200);
        $search = trim((string) $request->input('search', ''));

        $categories = GlobalMenuCategory::query()
            ->where('service_type', $serviceType)
            ->active()
            ->parents()
            ->with(['children' => fn ($query) => $query->active()->orderBy('display_order')->orderBy('name')])
            ->orderBy('display_order')
            ->orderBy('name')
            ->get()
            ->map(fn (GlobalMenuCategory $category) => $this->categoryPayload($category))
            ->values();

        if ($categories->isEmpty()) {
            $categories = $this->fallbackCategoriesFromStoreItems($serviceType);
        }

        $globalItems = MasterMenuItem::query()
            ->with(['cuisine', 'brand'])
            ->where('service_type', $serviceType)
            ->where('is_active', true)
            ->when($request->filled('category_id'), function ($query) use ($request) {
                $categoryId = (int) $request->input('category_id');
                $query->where(function ($inner) use ($categoryId) {
                    $inner->where('global_category_id', $categoryId)
                        ->orWhere('global_subcategory_id', $categoryId);
                });
            })
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('category_name', 'like', "%{$search}%")
                        ->orWhere('subcategory_name', 'like', "%{$search}%");
                });
            })
            ->orderBy('category_name')
            ->orderBy('subcategory_name')
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn (MasterMenuItem $item) => $this->globalItemPayload($item))
            ->values();

        // MasterMenuItem is a curated cross-restaurant template catalog (no price/stock of its
        // own — real prices only exist once a restaurant "adopts" an entry into its own menu),
        // and for most services it's sparsely populated or empty entirely, while real,
        // purchasable products already exist as restaurant-scoped MenuItem records (visible via
        // /home/sections, /restaurants/*). Previously this only topped up when the master
        // catalog was completely empty, so a service with e.g. 1 stray unpriced master item
        // (common — most services only have a handful) silently under-represented its real,
        // browsable catalog instead of falling back. Top up to $limit with real menu items
        // whenever the master catalog doesn't already fill the page, not just when it's empty.
        if ($globalItems->count() < $limit) {
            $fallbackItems = MenuItemResource::collection(
                $this->fallbackStoreItemQuery($serviceType, $search, $request->integer('category_id'))
                    ->limit($limit - $globalItems->count())
                    ->get()
            )->resolve();
            $globalItems = $globalItems->concat($fallbackItems)->values();
        }

        $restaurantMenu = null;
        $restaurantId = $request->integer('restaurant_id');
        if ($restaurantId > 0) {
            $restaurant = Restaurant::query()
                ->whereKey($restaurantId)
                ->where('service_type', $serviceType)
                ->where('is_verified', true)
                ->first();

            if ($restaurant) {
                $restaurantMenu = [
                    'restaurant' => [
                        'id' => $restaurant->id,
                        'name' => $restaurant->name,
                        'service_type' => $restaurant->service_type,
                        'is_open' => (bool) $restaurant->is_open,
                    ],
                    'items' => MenuItemResource::collection(
                        MenuItem::query()
                            ->where('restaurant_id', $restaurant->id)
                            ->where('is_available', true)
                            ->where(fn ($query) => $query->whereNull('approval_status')->orWhere('approval_status', 'approved'))
                            ->with(['category', 'cuisine', 'brand', 'restaurant'])
                            ->orderByDesc('is_bestseller')
                            ->orderBy('name')
                            ->get()
                    )->resolve(),
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'service_type' => $serviceType,
                'categories' => $categories,
                'global_menu_items' => $globalItems,
                'restaurant_menu' => $restaurantMenu,
            ],
        ]);
    }

    private function normalizeServiceType(string $serviceType): string
    {
        $serviceType = trim($serviceType) ?: 'food';
        $aliases = [
            'hyperlocal' => 'grocery',
            'hyperdash' => 'grocery',
        ];
        $serviceType = $aliases[$serviceType] ?? $serviceType;

        return Service::query()->where('slug', $serviceType)->where('is_active', true)->exists()
            ? $serviceType
            : 'food';
    }

    private function fallbackCategoriesFromStoreItems(string $serviceType)
    {
        try {
            $items = $this->fallbackStoreItemQuery($serviceType)
                ->limit(500)
                ->get();
        } catch (QueryException $exception) {
            Log::warning('Public menu fallback categories skipped after database temp-file error', [
                'service_type' => $serviceType,
                'message' => $exception->getMessage(),
            ]);

            return collect();
        }

        return $items
            ->groupBy(fn (MenuItem $item) => $this->categoryKey($item))
            ->map(function ($group, string $key) use ($serviceType) {
                /** @var MenuItem $first */
                $first = $group->first();
                [$categoryName, $subcategoryName] = $this->categoryNames($first);
                $subcategories = $group
                    ->groupBy(fn (MenuItem $item) => $this->subcategoryKey($item))
                    ->map(function ($subcategoryGroup, string $subcategoryKey) use ($serviceType, $categoryName) {
                        /** @var MenuItem $firstSubcategory */
                        $firstSubcategory = $subcategoryGroup->first();
                        [, $subcategoryName] = $this->categoryNames($firstSubcategory);
                        if ($subcategoryName === '') {
                            return null;
                        }

                        return [
                            'id' => $firstSubcategory->global_subcategory_id ?? $firstSubcategory->category?->global_subcategory_id ?? 'mapped-subcategory-'.md5($serviceType.'|'.$categoryName.'|'.$subcategoryName),
                            'parent_id' => $firstSubcategory->global_category_id ?? $firstSubcategory->category?->global_category_id,
                            'service_type' => $serviceType,
                            'name' => $subcategoryName,
                            'slug' => Str::slug($subcategoryName),
                            'description' => null,
                            'image' => $this->imageUrl($firstSubcategory->category?->image ?: $firstSubcategory->image),
                            'image_url' => $this->imageUrl($firstSubcategory->category?->image ?: $firstSubcategory->image),
                            'card_background_color' => null,
                            'card_text_color' => null,
                            'card_background_image' => null,
                            'card_background_image_url' => null,
                            'tax_rate' => $firstSubcategory->category?->tax_rate,
                            'commission_rate' => $firstSubcategory->category?->commission_rate,
                            'display_order' => $firstSubcategory->category?->display_order ?? 0,
                        ];
                    })
                    ->filter()
                    ->values();

                return [
                    'id' => $first->global_category_id ?? $first->category?->global_category_id ?? 'mapped-category-'.md5($serviceType.'|'.$categoryName),
                    'parent_id' => null,
                    'service_type' => $serviceType,
                    'name' => $categoryName,
                    'slug' => Str::slug($categoryName),
                    'description' => null,
                    'image' => $this->imageUrl($first->category?->image ?: $first->image),
                    'image_url' => $this->imageUrl($first->category?->image ?: $first->image),
                    'card_background_color' => null,
                    'card_text_color' => null,
                    'card_background_image' => null,
                    'card_background_image_url' => null,
                    'tax_rate' => $first->category?->tax_rate,
                    'commission_rate' => $first->category?->commission_rate,
                    'display_order' => $first->category?->display_order ?? 0,
                    'subcategories' => $subcategories,
                ];
            })
            ->sortBy('name')
            ->values();
    }

    private function fallbackStoreItemQuery(string $serviceType, string $search = '', ?int $categoryId = null)
    {
        return MenuItem::query()
            ->whereIn('restaurant_id', $this->verifiedStoreIdsQuery($serviceType))
            ->where('is_available', true)
            ->where(function ($query) {
                $query->where('track_inventory', false)
                    ->orWhereNull('track_inventory')
                    ->orWhere('stock_quantity', '>', 0);
            })
            ->where(function ($query) {
                $query->whereNull('approval_status')->orWhere('approval_status', 'approved');
            })
            ->when($categoryId !== null && $categoryId > 0, function ($query) use ($categoryId) {
                $query->where(function ($inner) use ($categoryId) {
                    $inner->where('global_category_id', $categoryId)
                        ->orWhere('global_subcategory_id', $categoryId)
                        ->orWhereHas('category', function ($categoryQuery) use ($categoryId) {
                            $categoryQuery->where('global_category_id', $categoryId)
                                ->orWhere('global_subcategory_id', $categoryId);
                        })
                        ->orWhereHas('masterMenuItem', function ($masterQuery) use ($categoryId) {
                            $masterQuery->where('global_category_id', $categoryId)
                                ->orWhere('global_subcategory_id', $categoryId);
                        });
                });
            })
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('category', fn ($categoryQuery) => $categoryQuery->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('masterMenuItem', function ($masterQuery) use ($search) {
                            $masterQuery->where('category_name', 'like', "%{$search}%")
                                ->orWhere('subcategory_name', 'like', "%{$search}%");
                        });
                });
            })
            ->with(['category', 'cuisine', 'brand', 'restaurant', 'masterMenuItem'])
            ->orderByDesc('is_bestseller')
            ->orderByDesc('is_recommended')
            ->orderByDesc('rating')
            ->orderBy('name');
    }

    private function verifiedStoreIdsQuery(string $serviceType)
    {
        return Restaurant::query()
            ->select('id')
            ->where('service_type', $serviceType)
            ->where('is_verified', true);
    }
    private function categoryKey(MenuItem $item): string
    {
        [$categoryName] = $this->categoryNames($item);

        return Str::lower($categoryName);
    }

    private function subcategoryKey(MenuItem $item): string
    {
        [, $subcategoryName] = $this->categoryNames($item);

        return Str::lower($subcategoryName);
    }

    private function categoryNames(MenuItem $item): array
    {
        $categoryName = trim((string) ($item->masterMenuItem?->category_name ?: $item->category?->name ?: 'Products'));
        $subcategoryName = trim((string) ($item->masterMenuItem?->subcategory_name ?: ''));

        if ($subcategoryName === '' && str_contains($categoryName, '/')) {
            [$categoryName, $subcategoryName] = array_map('trim', explode('/', $categoryName, 2));
        }

        return [$categoryName !== '' ? $categoryName : 'Products', $subcategoryName];
    }

    private function categoryPayload(GlobalMenuCategory $category): array
    {
        $image = $this->imageUrl($category->image);
        $cardBackgroundImage = $this->imageUrl($category->card_background_image);

        return [
            'id' => $category->id,
            'parent_id' => $category->parent_id,
            'service_type' => $category->service_type,
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => $category->description,
            'image' => $image,
            'image_url' => $image,
            'card_background_color' => $category->card_background_color,
            'card_text_color' => $category->card_text_color,
            'card_background_image' => $cardBackgroundImage,
            'card_background_image_url' => $cardBackgroundImage,
            'tax_rate' => $category->tax_rate,
            'commission_rate' => $category->commission_rate,
            'display_order' => $category->display_order,
            'icon' => $this->imageUrl($category->icon),
            'banner' => $this->imageUrl($category->banner),
            'is_featured' => (bool) $category->is_featured,
            'header_bg_color' => $category->header_bg_color,
            'header_font_color' => $category->header_font_color,
            'search_hints' => array_values((array) ($category->search_hints ?? [])),
            'seo_title' => $category->seo_title,
            'seo_description' => $category->seo_description,
            'default_attribute_set_id' => $category->default_attribute_set_id,
            'subcategories' => $category->children
                ->map(fn (GlobalMenuCategory $child) => $this->subcategoryPayload($child))
                ->values(),
        ];
    }

    private function subcategoryPayload(GlobalMenuCategory $category): array
    {
        $image = $this->imageUrl($category->image);
        $cardBackgroundImage = $this->imageUrl($category->card_background_image);

        return [
            'id' => $category->id,
            'parent_id' => $category->parent_id,
            'service_type' => $category->service_type,
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => $category->description,
            'image' => $image,
            'image_url' => $image,
            'card_background_color' => $category->card_background_color,
            'card_text_color' => $category->card_text_color,
            'card_background_image' => $cardBackgroundImage,
            'card_background_image_url' => $cardBackgroundImage,
            'tax_rate' => $category->tax_rate,
            'commission_rate' => $category->commission_rate,
            'display_order' => $category->display_order,
            'icon' => $this->imageUrl($category->icon),
            'banner' => $this->imageUrl($category->banner),
            'is_featured' => (bool) $category->is_featured,
            'header_bg_color' => $category->header_bg_color,
            'header_font_color' => $category->header_font_color,
            'search_hints' => array_values((array) ($category->search_hints ?? [])),
            'seo_title' => $category->seo_title,
            'seo_description' => $category->seo_description,
            'default_attribute_set_id' => $category->default_attribute_set_id,
        ];
    }

    private function globalItemPayload(MasterMenuItem $item): array
    {
        $images = collect($item->images ?? [])
            ->map(fn ($image) => $this->imageUrl((string) $image))
            ->filter()
            ->values();

        return [
            'id' => $item->id,
            'service_type' => $item->service_type,
            'global_category_id' => $item->global_category_id,
            'global_subcategory_id' => $item->global_subcategory_id,
            'category_name' => $item->category_name,
            'subcategory_name' => $item->subcategory_name,
            'cuisine_id' => $item->cuisine_id,
            'cuisine_name' => $item->cuisine?->name,
            'brand_id' => $item->brand_id,
            'brand_name' => $item->brand?->name,
            'name' => $item->name,
            'description' => $item->description,
            'food_type' => $item->food_type,
            'diet_label' => $item->diet_label,
            'images' => $images,
            'image' => $images->first(),
            'image_url' => $images->first(),
            'preparation_time' => $item->preparation_time,
            'gst' => $item->gst,
            'hsn_code' => $item->hsn_code,
            'variants' => $item->variants ?? [],
            'add_ons' => $item->add_ons ?? [],
        ];
    }

    private function imageUrl(?string $image): ?string
    {
        if (! $image) {
            return null;
        }

        return str_starts_with($image, 'http://') || str_starts_with($image, 'https://')
            ? $image
            : MediaStorage::url($image);
    }
}
