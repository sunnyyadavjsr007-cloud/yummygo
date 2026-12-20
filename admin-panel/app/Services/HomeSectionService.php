<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Cuisine;
use App\Models\DeliveryChargeSetting;
use App\Models\GlobalMenuCategory;
use App\Models\HomeSection;
use App\Models\HomePromo;
use App\Models\MasterMenuItem;
use App\Models\MenuItem;
use App\Models\Promotion;
use App\Models\Restaurant;
use App\Models\Service;
use App\Services\PromotionEngineService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class HomeSectionService
{
    private ?float $customerLatitude = null;
    private ?float $customerLongitude = null;
    private float $deliveryRadius = 15.0;
    private bool $deliveryZoneOnly = false;
    private ?int $categoryHomeId = null;
    private string $serviceType = 'food';
    private string $displayPlatform = 'app';

    public function adminSections(string $serviceType = 'food'): Collection
    {
        $this->serviceType = $this->normalizeServiceType($serviceType);
        $sections = HomeSection::query()
            ->where('service_type', $this->serviceType)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();
        $hiddenBuiltIns = $this->hiddenBuiltInTokens();

        return collect($this->resolveRuntimeOrder($sections))
            ->map(function (string $token, int $index) use ($sections, $hiddenBuiltIns): ?array {
                $builtIn = $this->builtInDefinitions()[$token] ?? null;
                if ($builtIn !== null) {
                    return [
                        'token' => $token,
                        'sort_order' => $index + 1,
                        'title' => $this->builtInTitle($token, $builtIn),
                        'subtitle' => $this->builtInSubtitle($token, $builtIn),
                        'type' => $builtIn['type'],
                        'source' => 'built_in',
                        'is_active' => ! in_array($token, $hiddenBuiltIns, true),
                        'model' => null,
                        'style' => $this->builtInSectionStyle($token),
                    ];
                }

                $id = (int) str_replace('home_section:', '', $token);
                $section = $sections->firstWhere('id', $id);

                if ($section === null) {
                    return null;
                }

                return [
                    'token' => $token,
                    'sort_order' => $index + 1,
                    'title' => $section->title,
                    'subtitle' => $section->subtitle,
                    'type' => $section->section_type,
                    'source' => 'dynamic',
                    'is_active' => $section->isLive(),
                    'model' => $section,
                ];
            })
            ->filter()
            ->values();
    }

    public function publicSections(
        ?float $latitude = null,
        ?float $longitude = null,
        float $radius = 15.0,
        bool $deliveryZoneOnly = false,
        string $serviceType = 'food',
        string $displayPlatform = 'app',
        ?int $categoryId = null
    ): Collection
    {
        $this->serviceType = $this->normalizeServiceType($serviceType);
        $this->displayPlatform = in_array($displayPlatform, ['web', 'app'], true) ? $displayPlatform : 'app';
        $this->customerLatitude = $latitude;
        $this->customerLongitude = $longitude;
        $this->deliveryRadius = max(1.0, min(100.0, $radius));
        $this->deliveryZoneOnly = $deliveryZoneOnly;
        $this->categoryHomeId = $categoryId !== null && $categoryId > 0 ? $categoryId : null;

        $sections = HomeSection::query()
            ->where('service_type', $this->serviceType)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();
        $categoryId = $this->categoryHomeId;
        $sections = $sections->filter(function (HomeSection $section) use ($categoryId): bool {
            $targetIds = collect(($section->configuration ?? [])['category_home_ids'] ?? [])
                ->map(fn ($id) => (int) $id)
                ->all();

            return $categoryId === null
                ? $targetIds === []
                : in_array($categoryId, $targetIds, true);
        })->values();
        $hiddenBuiltIns = $this->hiddenBuiltInTokens();

        return collect($this->resolveRuntimeOrder($sections))
            ->map(function (string $token) use ($sections, $hiddenBuiltIns): ?array {
                try {
                    $builtIn = $this->builtInDefinitions()[$token] ?? null;
                    if ($builtIn !== null) {
                        if ($this->categoryHomeId !== null) {
                            return null;
                        }
                        if (in_array($token, $hiddenBuiltIns, true)) {
                            return null;
                        }

                        return $this->resolveBuiltInSection($token, $builtIn);
                    }

                    $id = (int) str_replace('home_section:', '', $token);
                    $section = $sections->firstWhere('id', $id);

                    if ($section === null || ! $section->isLive()) {
                        return null;
                    }

                    if ($this->categoryHomeId !== null && $section->data_source === 'auto') {
                        $configuration = $section->configuration ?? [];
                        $configuration['global_category_ids'] = [$this->categoryHomeId];
                        $configuration['shelf_global_category_ids'] = [$this->categoryHomeId];
                        $section->configuration = $configuration;
                    }

                    return $this->resolveDynamicSection($section);
                } catch (\Throwable $exception) {
                    Log::error('Home section resolver failed', [
                        'token' => $token,
                        'service_type' => $this->serviceType,
                        'latitude' => $this->customerLatitude,
                        'longitude' => $this->customerLongitude,
                        'radius' => $this->deliveryRadius,
                        'message' => $exception->getMessage(),
                        'exception' => $exception::class,
                    ]);

                    return null;
                }
            })
            ->filter(fn (?array $section) => $section !== null && ($section['enabled'] ?? false) === true)
            ->values();

        if ($this->categoryHomeId !== null && $resolved->isEmpty()) {
            return $this->resolveCategoryHomeFallback($this->categoryHomeId);
        }

        return $resolved;
    }

    private function resolveCategoryHomeFallback(int $categoryId): Collection
    {
        $category = GlobalMenuCategory::query()
            ->where('service_type', $this->serviceType)
            ->active()
            ->find($categoryId);
        if ($category === null) {
            return collect();
        }

        $section = new HomeSection([
            'title' => 'Popular in '.$category->name,
            'subtitle' => 'Shop popular products from '.$category->name,
            'section_type' => 'popular_dishes',
            'data_source' => 'auto',
            'configuration' => [
                'limit' => 18,
                'global_category_ids' => [$categoryId],
                'shelf_global_category_ids' => [$categoryId],
            ],
        ]);
        $resolved = $this->resolveAutoPopularDishesSection($section);
        $resolved['token'] = 'category_home:fallback:'.$categoryId;

        return ($resolved['enabled'] ?? false) ? collect([$resolved]) : collect();
    }

    public function reorder(array $orderedTokens): void
    {
        $sections = HomeSection::query()
            ->where('service_type', $this->serviceType)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();

        $sanitized = $this->sanitizeRuntimeOrder($orderedTokens, $sections);
        AppSetting::setValue($this->sectionOrderSettingKey(), json_encode($sanitized));

        $dynamicTokens = array_values(array_filter(
            $sanitized,
            static fn (string $token) => str_starts_with($token, 'home_section:')
        ));

        foreach ($dynamicTokens as $index => $token) {
            $id = (int) str_replace('home_section:', '', $token);
            HomeSection::query()->whereKey($id)->update(['display_order' => $index + 1]);
        }
    }

    public function toggleBuiltInVisibility(string $token): bool
    {
        if (! array_key_exists($token, $this->builtInDefinitions())) {
            abort(404);
        }

        $hidden = $this->hiddenBuiltInTokens();
        $wasHidden = in_array($token, $hidden, true);

        if ($wasHidden) {
            $hidden = array_values(array_diff($hidden, [$token]));
        } else {
            $hidden[] = $token;
            $hidden = array_values(array_unique($hidden));
        }

        AppSetting::setValue($this->hiddenBuiltInSettingKey(), json_encode($hidden));

        return ! $wasHidden;
    }

    public function updateBuiltInContent(string $token, ?string $title, ?string $subtitle, ?array $style = null): void
    {
        if (! array_key_exists($token, $this->builtInDefinitions())) {
            abort(404);
        }

        AppSetting::setValue($this->builtInTitleKey($token), trim((string) $title));
        AppSetting::setValue($this->builtInSubtitleKey($token), trim((string) $subtitle));

        if ($style !== null) {
            AppSetting::setValue($this->builtInStyleKey($token), json_encode(array_merge($style, [
                'background_color' => $style['background_color'] ?? '#FFFFFF',
                'background_opacity' => max(0, min(1, (float) ($style['background_opacity'] ?? 0.88))),
                'background_image' => $style['background_image'] ?? null,
            ])));
        }
    }
    public function builtInDefinitions(): array
    {
        if ($this->serviceType !== 'food') {
            return [
                'categories' => [
                    'title' => 'Shop By Category',
                    'subtitle' => 'Browse '.($this->serviceLabel()).' essentials by category',
                    'type' => 'categories',
                ],
                'promo_category_grid' => [
                    'title' => 'Promo Picks',
                    'subtitle' => 'Explore curated deals and collections',
                    'type' => 'promo_category_grid',
                ],
                'subcategory_products' => [
                    'title' => 'Shop By Subcategory',
                    'subtitle' => 'Browse popular '.($this->serviceLabel()).' products by shelf',
                    'type' => 'subcategory_product_sections',
                ],
                ...$this->promotionBuiltInDefinitions(),
            ];
        }

        return [
            'categories' => [
                'title' => 'Explore Categories',
                'subtitle' => 'Discover food by cuisines & categories',
                'type' => 'categories',
            ],
            'promo_category_grid' => [
                'title' => 'Promo Picks',
                'subtitle' => 'Explore curated deals and collections',
                'type' => 'promo_category_grid',
            ],
            ...$this->promotionBuiltInDefinitions(),
            'restaurant_discovery' => [
                'title' => 'Stores Near You',
                'subtitle' => 'Discover the best stores in your area',
                'type' => 'restaurant_discovery',
            ],
        ];
    }

    public function resolveRuntimeOrder(Collection $sections): array
    {
        $stored = json_decode((string) AppSetting::getValue($this->sectionOrderSettingKey(), '[]'), true);

        return $this->sanitizeRuntimeOrder(
            is_array($stored) ? $stored : [],
            $sections,
            $this->defaultRuntimeOrder($sections)
        );
    }

    private function defaultRuntimeOrder(Collection $sections): array
    {
        $dynamicTokens = $sections
            ->map(fn (HomeSection $section) => 'home_section:'.$section->id)
            ->values()
            ->all();
        $builtIns = array_keys($this->builtInDefinitions());
        $beforeDynamic = array_values(array_intersect(['categories', 'promo_category_grid', 'subcategory_products'], $builtIns));
        $afterDynamic = array_values(array_intersect(['restaurant_discovery'], $builtIns));

        return [
            ...$beforeDynamic,
            ...$dynamicTokens,
            ...$afterDynamic,
        ];
    }

    private function sanitizeRuntimeOrder(array $tokens, Collection $sections, ?array $defaultOrder = null): array
    {
        $dynamicTokens = $sections
            ->map(fn (HomeSection $section) => 'home_section:'.$section->id)
            ->values()
            ->all();

        $knownTokens = array_values(array_unique([
            ...array_keys($this->builtInDefinitions()),
            ...$dynamicTokens,
        ]));

        $ordered = array_values(array_filter(
            array_map('strval', $tokens),
            static fn (string $token) => in_array($token, $knownTokens, true)
        ));

        $missing = array_values(array_diff($defaultOrder ?? $knownTokens, $ordered));

        return array_values(array_unique([...$ordered, ...$missing]));
    }

    private function resolveBuiltInSection(string $token, array $definition): ?array
    {
        if ($token === 'categories') {
            $items = GlobalMenuCategory::query()
                ->where('service_type', $this->serviceType)
                ->active()
                ->parents()
                ->with(['children' => fn ($query) => $query->active()->orderBy('display_order')->orderBy('name')])
                ->orderBy('display_order')
                ->orderBy('name')
                ->limit(20)
                ->get(['id', 'name', 'slug', 'description', 'image', 'card_background_color', 'card_background_image', 'card_text_color']);

            if ($items->isNotEmpty()) {
                $items = $this->attachCuisineImagesToGlobalCategories($items);
            }

            if ($items->isEmpty()) {
                $items = $this->fallbackCategoryItemsFromStoreItems(20);
            }

            if ($items->isEmpty() && $this->serviceType === 'food') {
                $items = Cuisine::query()
                    ->where('is_active', true)
                    ->orderByDesc('popular')
                    ->orderBy('display_order')
                    ->orderBy('name')
                    ->limit(20)
                    ->get(['id', 'name', 'icon', 'image']);
            }

            $items = $this->withCategoryCardBackgroundUrls($items);

            return [
                'token' => $token,
                'type' => 'categories',
                'title' => $this->builtInTitle($token, $definition),
                'subtitle' => $this->builtInSubtitle($token, $definition),
                'enabled' => $items->isNotEmpty(),
                'items' => $items,
                'style' => $this->builtInSectionStyle($token),
            ];
        }

        if ($token === 'promo_category_grid') {
            return $this->resolveBuiltInHomePromoGridSection($token, $definition);
        }

        if ($token === 'subcategory_products') {
            return $this->resolveSubcategoryProductsSection($token, $definition);
        }

        if ($token === 'restaurant_discovery') {
            return [
                'token' => $token,
                'type' => 'restaurant_discovery',
                'title' => $this->builtInTitle($token, $definition),
                'subtitle' => $this->builtInSubtitle($token, $definition),
                'enabled' => true,
                'items' => collect(),
                'style' => $this->builtInSectionStyle($token),
            ];
        }

        return null;
    }

    private function resolveSubcategoryProductsSection(string $token, array $definition): ?array
    {
        if ($this->deliveryZoneOnly && ! $this->hasCustomerLocation()) {
            return [
                'token' => $token,
                'type' => 'subcategory_product_sections',
                'title' => $this->builtInTitle($token, $definition),
                'subtitle' => $this->builtInSubtitle($token, $definition),
                'enabled' => false,
                'items' => [],
                'style' => $this->builtInSectionStyle($token),
            ];
        }

        $style = $this->builtInSectionStyle($token);
        $selectedSubcategoryIds = collect($style['selected_subcategory_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();

        $subcategories = GlobalMenuCategory::query()
            ->where('service_type', $this->serviceType)
            ->active()
            ->whereNotNull('parent_id')
            ->when($selectedSubcategoryIds->isNotEmpty(), fn ($query) => $query->whereIn('id', $selectedSubcategoryIds->all()))
            ->with(['parent' => fn ($query) => $query->active()])
            ->orderBy('display_order')
            ->orderBy('name')
            ->limit($selectedSubcategoryIds->isNotEmpty() ? $selectedSubcategoryIds->count() : 18)
            ->get(['id', 'parent_id', 'name', 'slug', 'description', 'image', 'card_background_color', 'card_background_image', 'card_text_color', 'display_order']);

        if ($selectedSubcategoryIds->isNotEmpty()) {
            $positions = $selectedSubcategoryIds->flip();
            $subcategories = $subcategories->sortBy(fn ($subcategory) => $positions[(int) $subcategory->id] ?? PHP_INT_MAX)->values();
        }

        $items = $subcategories
            ->map(function (GlobalMenuCategory $subcategory) use ($style): ?array {
                if (! $subcategory->parent) {
                    return null;
                }

                $products = $this->productsForGlobalSubcategory($subcategory, 36);
                if ($products->isEmpty()) {
                    return null;
                }

                return $this->applyBuiltInSubcategoryMediaOverrides($this->subcategoryProductPayload($subcategory, $products), $style);

            })
            ->filter()
            ->take(8)
            ->values();

        if ($items->isEmpty()) {
            $items = $this->resolveNamedSubcategoryProductItems();
        }

        return [
            'token' => $token,
            'type' => 'subcategory_product_sections',
            'title' => $this->builtInTitle($token, $definition),
            'subtitle' => $this->builtInSubtitle($token, $definition),
            'enabled' => $items->isNotEmpty(),
            'items' => $items->all(),
            'style' => $this->builtInSectionStyle($token),
        ];
    }

    private function withCategoryCardBackgroundUrls(Collection $items): Collection
    {
        return $items->map(function ($item) {
            $rawBackground = data_get($item, 'card_background_image');
            $backgroundUrl = is_string($rawBackground) && $rawBackground !== ''
                ? $this->resolveStoredOrAbsoluteImage($rawBackground)
                : null;

            if (is_array($item)) {
                $item['card_background_image_url'] = $backgroundUrl;

                return $item;
            }

            if (is_object($item) && method_exists($item, 'setAttribute')) {
                $item->setAttribute('card_background_image_url', $backgroundUrl);
            }

            return $item;
        });
    }

    private function subcategoryProductPayload(GlobalMenuCategory $subcategory, Collection $products): array
    {
        $image = $this->resolveStoredOrAbsoluteImage($subcategory->image);
        $cardBackgroundImage = $this->resolveStoredOrAbsoluteImage($subcategory->card_background_image);

        return [
            'id' => $subcategory->id,
            'subcategory_id' => $subcategory->id,
            'name' => $subcategory->name,
            'title' => $subcategory->name,
            'parent_id' => $subcategory->parent_id,
            'parent_name' => $subcategory->parent?->name,
            'image' => $image,
            'image_url' => $image,
            'card_background_color' => $subcategory->card_background_color,
            'card_background_image' => $cardBackgroundImage,
            'card_background_image_url' => $cardBackgroundImage,
            'card_text_color' => $subcategory->card_text_color,
            'products' => $products->values()->all(),
            'product_count' => $products->count(),
        ];
    }
    private function applyBuiltInSubcategoryMediaOverrides(array $payload, array $style): array
    {
        $id = (string) ($payload['subcategory_id'] ?? $payload['id'] ?? '');
        $overrides = is_array($style['subcategory_media'] ?? null) ? $style['subcategory_media'] : [];
        $override = is_array($overrides[$id] ?? null) ? $overrides[$id] : [];

        if ($override === []) {
            return $payload;
        }

        if (! empty($override['image_url'])) {
            $payload['image'] = $override['image_url'];
            $payload['image_url'] = $override['image_url'];
        }

        if (! empty($override['card_background_image_url'])) {
            $payload['card_background_image'] = $override['card_background_image_url'];
            $payload['card_background_image_url'] = $override['card_background_image_url'];
        }

        if (! empty($override['card_background_color'])) {
            $payload['card_background_color'] = $override['card_background_color'];
        }

        if (! empty($override['card_text_color'])) {
            $payload['card_text_color'] = $override['card_text_color'];
        }

        return $payload;
    }
    private function shouldResolveAsGrocerySubcategoryProducts(HomeSection $section): bool
    {
        if ($this->serviceType === 'food') {
            return false;
        }

        $configuration = $section->configuration ?? [];
        $categoryIds = collect($configuration['global_category_ids'] ?? [])->filter();
        $target = $this->contentTarget($section);
        $label = Str::lower(trim($section->title.' '.$section->subtitle));

        return str_contains($label, 'subcategory')
            || str_contains($label, 'sub category')
            || str_contains($label, 'shop by sub')
            || str_contains($label, 'shelf')
            || ($target === 'products' && $categoryIds->isNotEmpty() && empty($configuration['menu_item_ids']));
    }

    private function resolveDynamicSubcategoryProductsSection(HomeSection $section): ?array
    {
        if ($this->deliveryZoneOnly && ! $this->hasCustomerLocation()) {
            return [
                'token' => 'home_section:'.$section->id,
                'type' => 'subcategory_product_sections',
                'title' => $section->title,
                'subtitle' => $section->subtitle,
                'enabled' => false,
                'strict_items' => true,
                'items' => [],
                'style' => $this->sectionStyle($section),
            ];
        }

        $configuration = $section->configuration ?? [];
        $categoryIds = collect($configuration['global_category_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();

        $subcategories = $categoryIds->isEmpty()
            ? GlobalMenuCategory::query()
                ->where('service_type', $this->serviceType)
                ->active()
                ->whereNotNull('parent_id')
                ->with(['parent' => fn ($query) => $query->active()])
                ->orderBy('display_order')
                ->orderBy('name')
                ->limit(18)
                ->get(['id', 'parent_id', 'name', 'slug', 'description', 'image', 'card_background_color', 'card_background_image', 'card_text_color', 'display_order'])
            : $this->selectedGlobalSubcategories($categoryIds);

        $limit = max(8, min(48, (int) ($configuration['limit'] ?? 8)));
        $items = $subcategories
            ->map(function (GlobalMenuCategory $subcategory) use ($limit): ?array {
                if (! $subcategory->parent) {
                    return null;
                }

                $products = $this->productsForGlobalSubcategory($subcategory, $limit);
                if ($products->isEmpty()) {
                    return null;
                }

                return $this->subcategoryProductPayload($subcategory, $products);

            })
            ->filter()
            ->take(8)
            ->values();

        if ($items->isEmpty() && $categoryIds->isEmpty()) {
            $items = $this->resolveNamedSubcategoryProductItems();
        }

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'subcategory_product_sections',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => $items->isNotEmpty(),
            'strict_items' => true,
            'items' => $items->all(),
            'style' => $this->sectionStyle($section),
        ];
    }

    private function selectedGlobalSubcategories(Collection $categoryIds): Collection
    {
        $categories = GlobalMenuCategory::query()
            ->where('service_type', $this->serviceType)
            ->active()
            ->whereIn('id', $categoryIds->all())
            ->with([
                'parent' => fn ($query) => $query->active(),
                'children' => fn ($query) => $query->active()->orderBy('display_order')->orderBy('name'),
            ])
            ->orderBy('display_order')
            ->orderBy('name')
            ->get(['id', 'parent_id', 'name', 'slug', 'description', 'image', 'card_background_color', 'card_background_image', 'card_text_color', 'display_order']);

        return $categories
            ->flatMap(fn (GlobalMenuCategory $category) => $category->parent_id ? [$category] : $category->children)
            ->filter(fn (GlobalMenuCategory $category) => $category->parent !== null)
            ->unique('id')
            ->values();
    }

    private function resolveNamedSubcategoryProductItems(): Collection
    {
        $items = MasterMenuItem::query()
            ->where('service_type', $this->serviceType)
            ->where('is_active', true)
            ->whereNotNull('subcategory_name')
            ->where('subcategory_name', '!=', '')
            ->select('category_name', 'subcategory_name')
            ->groupBy('category_name', 'subcategory_name')
            ->orderBy('category_name')
            ->orderBy('subcategory_name')
            ->limit(18)
            ->get()
            ->map(function (MasterMenuItem $row): ?array {
                $categoryName = trim((string) $row->category_name);
                $subcategoryName = trim((string) $row->subcategory_name);
                if ($subcategoryName === '') {
                    return null;
                }

                $products = $this->productsForNamedSubcategory($categoryName, $subcategoryName, 36);
                if ($products->isEmpty()) {
                    return null;
                }

                return [
                    'id' => Str::slug($categoryName.'-'.$subcategoryName),
                    'subcategory_id' => null,
                    'name' => $subcategoryName,
                    'title' => $subcategoryName,
                    'parent_id' => null,
                    'parent_name' => $categoryName,
                    'image' => $products->first()['image_url'] ?? $products->first()['image'] ?? null,
                    'image_url' => $products->first()['image_url'] ?? $products->first()['image'] ?? null,
                    'products' => $products->values()->all(),
                    'product_count' => $products->count(),
                ];
            })
            ->filter()
            ->take(8)
            ->values();

        if ($items->isNotEmpty()) {
            return $items;
        }

        $availableItems = $this->availableServiceMenuItemQuery(true)
            ->limit(500)
            ->get();
        $globalCategories = $this->globalCategoriesForMenuItems($availableItems);

        return $availableItems
            ->groupBy(fn (MenuItem $item) => $this->categoryNameForMenuItem($item, $globalCategories).'|'.$this->subcategoryNameForMenuItem($item, $globalCategories))
            ->map(function (Collection $group, string $key) use ($globalCategories): ?array {
                /** @var MenuItem $first */
                $first = $group->first();
                $categoryName = $this->categoryNameForMenuItem($first, $globalCategories);
                $subcategoryName = $this->subcategoryNameForMenuItem($first, $globalCategories);

                if ($subcategoryName === '') {
                    return null;
                }

                $products = $group
                    ->take(36)
                    ->map(fn (MenuItem $item) => $this->formatHomeMenuItem($item))
                    ->values();

                return [
                    'id' => Str::slug($categoryName.'-'.$subcategoryName),
                    'subcategory_id' => $first->category?->global_subcategory_id ?? $first->masterMenuItem?->global_subcategory_id,
                    'name' => $subcategoryName,
                    'title' => $subcategoryName,
                    'parent_id' => $first->category?->global_category_id ?? $first->masterMenuItem?->global_category_id,
                    'parent_name' => $categoryName,
                    'image' => $products->first()['image_url'] ?? $products->first()['image'] ?? null,
                    'image_url' => $products->first()['image_url'] ?? $products->first()['image'] ?? null,
                    'products' => $products->all(),
                    'product_count' => $products->count(),
                ];
            })
            ->filter()
            ->take(8)
            ->values();
    }

    private function productsForGlobalSubcategory(GlobalMenuCategory $subcategory, int $limit): Collection
    {
        $limit = max(8, min(48, $limit));

        if (! $this->hasCustomerLocation()) {
            $items = MasterMenuItem::query()
                ->where('service_type', $this->serviceType)
                ->where('is_active', true)
                ->where(function ($query) use ($subcategory) {
                    $query->where('global_subcategory_id', $subcategory->id)
                        ->orWhere(function ($nested) use ($subcategory) {
                            $nested->where('category_name', $subcategory->parent?->name)
                                ->where('subcategory_name', $subcategory->name);
                        });
                })
                ->with('brand')
                ->orderByDesc('updated_at')
                ->orderBy('name')
                ->limit($limit)
                ->get();
            if ($items->isNotEmpty()) {
                $pricesByMasterId = $this->minimumMenuItemsForMasterItems($items->pluck('id')->all());

                return $items
                    ->map(fn (MasterMenuItem $item) => $this->formatHomeMasterMenuItem($item, $pricesByMasterId->get($item->id)))
                    ->values();
            }

            return $this->namedSubcategoryMenuItemQuery(
                (string) ($subcategory->parent?->name ?? ''),
                (string) $subcategory->name,
                false
            )
                ->limit($limit)
                ->get()
                ->map(fn (MenuItem $item) => $this->formatHomeMenuItem($item))
                ->values();
        }

        $nearbyItems = $this->subcategoryMenuItemQuery($subcategory, true)
            ->limit($limit)
            ->get();

        if ($nearbyItems->isEmpty()) {
            $nearbyItems = $this->namedSubcategoryMenuItemQuery(
                (string) ($subcategory->parent?->name ?? ''),
                (string) $subcategory->name,
                true
            )
                ->limit($limit)
                ->get();
        }

        return $nearbyItems->map(fn (MenuItem $item) => $this->formatHomeMenuItem($item))->values();
    }

    private function subcategoryMenuItemQuery(GlobalMenuCategory $subcategory, bool $nearby)
    {
        return MenuItem::query()
            ->whereHas('restaurant', fn ($restaurantQuery) => $restaurantQuery->where('service_type', $this->serviceType))
            ->where('is_available', true)
            ->where(function ($query) {
                $query->where('track_inventory', false)
                    ->orWhereNull('track_inventory')
                    ->orWhere('stock_quantity', '>', 0);
            })
            ->where(function ($builder) {
                $builder->whereNull('approval_status')
                    ->orWhere('approval_status', 'approved');
            })
            ->where(function ($query) use ($subcategory) {
                $query->whereHas('masterMenuItem', function ($masterQuery) use ($subcategory) {
                    $masterQuery->where(function ($builder) use ($subcategory) {
                        $builder->where('global_subcategory_id', $subcategory->id)
                            ->orWhere(function ($nested) use ($subcategory) {
                                $nested->where('category_name', $subcategory->parent?->name)
                                    ->where('subcategory_name', $subcategory->name);
                            });
                    });
                })->orWhereHas('category', function ($categoryQuery) use ($subcategory) {
                    $categoryQuery
                        ->where('global_subcategory_id', $subcategory->id)
                        ->orWhere(function ($nested) use ($subcategory) {
                            $nested
                                ->where('global_category_id', $subcategory->parent_id)
                                ->where('name', $subcategory->name);
                        });
                });
            })
            ->whereHas('restaurant', function ($query) use ($nearby) {
                $query->where('is_verified', true);
                if ($nearby) {
                    $this->applyNearbyRestaurantFilter($query);
                }
            })
            ->with(['restaurant', 'brand', 'category', 'masterMenuItem'])
            ->orderByDesc('is_bestseller')
            ->orderByDesc('is_recommended')
            ->orderByDesc('rating')
            ->orderByDesc('total_orders')
            ->orderBy('name');
    }

    private function productsForNamedSubcategory(string $categoryName, string $subcategoryName, int $limit): Collection
    {
        $limit = max(8, min(48, $limit));

        if (! $this->hasCustomerLocation()) {
            $items = MasterMenuItem::query()
                ->where('service_type', $this->serviceType)
                ->where('is_active', true)
                ->where('subcategory_name', $subcategoryName)
                ->when($categoryName !== '', fn ($query) => $query->where('category_name', $categoryName))
                ->with('brand')
                ->orderByDesc('updated_at')
                ->orderBy('name')
                ->limit($limit)
                ->get();
            if ($items->isNotEmpty()) {
                $pricesByMasterId = $this->minimumMenuItemsForMasterItems($items->pluck('id')->all());

                return $items
                    ->map(fn (MasterMenuItem $item) => $this->formatHomeMasterMenuItem($item, $pricesByMasterId->get($item->id)))
                    ->values();
            }

            return $this->namedSubcategoryMenuItemQuery($categoryName, $subcategoryName, false)
                ->limit($limit)
                ->get()
                ->map(fn (MenuItem $item) => $this->formatHomeMenuItem($item))
                ->values();
        }

        $nearbyItems = $this->namedSubcategoryMenuItemQuery($categoryName, $subcategoryName, true)
            ->limit($limit)
            ->get();

        return $nearbyItems->map(fn (MenuItem $item) => $this->formatHomeMenuItem($item))->values();
    }

    private function namedSubcategoryMenuItemQuery(string $categoryName, string $subcategoryName, bool $nearby)
    {
        $matchingSubcategoryIds = GlobalMenuCategory::query()
            ->where('service_type', $this->serviceType)
            ->active()
            ->whereNotNull('parent_id')
            ->where('name', $subcategoryName)
            ->when($categoryName !== '', fn ($query) => $query->whereHas('parent', fn ($parentQuery) => $parentQuery->where('name', $categoryName)))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();
        $matchingParentIds = GlobalMenuCategory::query()
            ->where('service_type', $this->serviceType)
            ->active()
            ->parents()
            ->when($categoryName !== '', fn ($query) => $query->where('name', $categoryName))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();

        return MenuItem::query()
            ->whereHas('restaurant', fn ($restaurantQuery) => $restaurantQuery->where('service_type', $this->serviceType))
            ->where('is_available', true)
            ->where(function ($query) {
                $query->where('track_inventory', false)
                    ->orWhereNull('track_inventory')
                    ->orWhere('stock_quantity', '>', 0);
            })
            ->where(function ($builder) {
                $builder->whereNull('approval_status')
                    ->orWhere('approval_status', 'approved');
            })
            ->where(function ($query) use ($categoryName, $subcategoryName, $matchingParentIds, $matchingSubcategoryIds) {
                $query->whereHas('masterMenuItem', function ($masterQuery) use ($categoryName, $subcategoryName) {
                    $masterQuery->where('subcategory_name', $subcategoryName)
                        ->when($categoryName !== '', fn ($builder) => $builder->where('category_name', $categoryName));
                })->orWhereHas('category', function ($categoryQuery) use ($categoryName, $subcategoryName, $matchingParentIds, $matchingSubcategoryIds) {
                    $categoryQuery->where(function ($builder) use ($categoryName, $subcategoryName, $matchingParentIds, $matchingSubcategoryIds) {
                        $builder->where('name', $subcategoryName);

                        if ($matchingSubcategoryIds->isNotEmpty()) {
                            $builder->orWhereIn('global_subcategory_id', $matchingSubcategoryIds->all())
                                ->orWhereIn('global_category_id', $matchingSubcategoryIds->all());
                        }

                        if ($matchingParentIds->isNotEmpty()) {
                            $builder->orWhere(function ($nested) use ($matchingParentIds, $subcategoryName) {
                                $nested->whereIn('global_category_id', $matchingParentIds->all())
                                    ->where('name', $subcategoryName);
                            });
                        }

                        if ($categoryName !== '') {
                            $builder->orWhere('name', $categoryName.' / '.$subcategoryName)
                                ->orWhere('name', $categoryName.' > '.$subcategoryName);
                        }
                    });
                });
            })
            ->whereHas('restaurant', function ($query) use ($nearby) {
                $query->where('is_verified', true);
                if ($nearby) {
                    $this->applyNearbyRestaurantFilter($query);
                }
            })
            ->with(['restaurant', 'brand', 'category', 'masterMenuItem'])
            ->orderByDesc('is_bestseller')
            ->orderByDesc('is_recommended')
            ->orderByDesc('rating')
            ->orderByDesc('total_orders')
            ->orderBy('name');
    }

    private function fallbackCategoryItemsFromStoreItems(int $limit): Collection
    {
        $availableItems = $this->availableServiceMenuItemQuery(true)
            ->limit(500)
            ->get();
        $globalCategories = $this->globalCategoriesForMenuItems($availableItems);

        return $availableItems
            ->groupBy(fn (MenuItem $item) => $this->categoryNameForMenuItem($item, $globalCategories))
            ->map(function (Collection $group, string $categoryName) use ($globalCategories): array {
                /** @var MenuItem $first */
                $first = $group->first();
                $image = $this->resolveStoredOrAbsoluteImage($first->category?->image ?: $first->image);
                $globalCategory = $this->globalCategoryForMenuItem($first, $globalCategories);

                return [
                    'id' => $globalCategory?->id ?? $first->category?->global_category_id ?? $first->masterMenuItem?->global_category_id ?? 'mapped-category-'.md5($this->serviceType.'|'.$categoryName),
                    'name' => $categoryName,
                    'service_type' => $this->serviceType,
                    'slug' => Str::slug($categoryName),
                    'description' => null,
                    'icon' => null,
                    'image' => $image,
                    'image_url' => $image,
                    'card_background_color' => $first->category?->card_background_color,
                    'card_background_image' => null,
                    'card_background_image_url' => null,
                    'card_text_color' => null,
                ];
            })
            ->sortBy('name')
            ->take($limit)
            ->values();
    }

    private function availableServiceMenuItemQuery(bool $nearby)
    {
        $query = MenuItem::query();

        if ($nearby && $this->hasCustomerLocation()) {
            $query->whereHas('restaurant', function ($query) {
                $query->where('service_type', $this->serviceType)
                    ->where('is_verified', true);
                $this->applyNearbyRestaurantFilter($query);
            });
        } else {
            $query->whereIn('restaurant_id', $this->verifiedStoreIdsQuery($this->serviceType));
        }

        return $query
            ->where('is_available', true)
            ->where(function ($query) {
                $query->where('track_inventory', false)
                    ->orWhereNull('track_inventory')
                    ->orWhere('stock_quantity', '>', 0);
            })
            ->where(function ($query) {
                $query->whereNull('approval_status')
                    ->orWhere('approval_status', 'approved');
            })
            ->with(['restaurant', 'brand', 'category', 'masterMenuItem'])
            ->orderByDesc('is_bestseller')
            ->orderByDesc('is_recommended')
            ->orderByDesc('rating')
            ->orderByDesc('total_orders')
            ->orderBy('name');
    }

    private function categoryNameForMenuItem(MenuItem $item, ?Collection $globalCategories = null): string
    {
        $masterCategoryName = trim((string) ($item->masterMenuItem?->category_name ?: ''));
        if ($masterCategoryName !== '') {
            if (str_contains($masterCategoryName, '/')) {
                [$masterCategoryName] = array_map('trim', explode('/', $masterCategoryName, 2));
            }

            return $masterCategoryName !== '' ? $masterCategoryName : 'Products';
        }

        $globalCategory = $this->globalCategoryForMenuItem($item, $globalCategories);
        if ($globalCategory) {
            return trim((string) $globalCategory->name) ?: 'Products';
        }

        $name = trim((string) ($item->category?->name ?: 'Products'));
        if (str_contains($name, '/')) {
            [$name] = array_map('trim', explode('/', $name, 2));
        }

        return $name !== '' ? $name : 'Products';
    }

    private function subcategoryNameForMenuItem(MenuItem $item, ?Collection $globalCategories = null): string
    {
        $name = trim((string) ($item->masterMenuItem?->subcategory_name ?: ''));
        if ($name !== '') {
            return $name;
        }

        $globalSubcategory = $this->globalSubcategoryForMenuItem($item, $globalCategories);
        if ($globalSubcategory) {
            return trim((string) $globalSubcategory->name);
        }

        $categoryName = trim((string) ($item->category?->name ?: ''));
        if (str_contains($categoryName, '/')) {
            [, $name] = array_map('trim', explode('/', $categoryName, 2));
        }

        return $name;
    }

    private function globalCategoriesForMenuItems(Collection $items): Collection
    {
        $ids = $items
            ->flatMap(fn (MenuItem $item) => [
                $item->category?->global_category_id,
                $item->category?->global_subcategory_id,
                $item->masterMenuItem?->global_category_id,
                $item->masterMenuItem?->global_subcategory_id,
            ])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return GlobalMenuCategory::query()
            ->whereIn('id', $ids->all())
            ->with('parent')
            ->get()
            ->keyBy('id');
    }

    private function globalCategoryForMenuItem(MenuItem $item, ?Collection $globalCategories = null): ?GlobalMenuCategory
    {
        $globalCategories ??= collect();

        $subcategoryId = (int) ($item->category?->global_subcategory_id ?: $item->masterMenuItem?->global_subcategory_id ?: 0);
        if ($subcategoryId > 0) {
            $subcategory = $globalCategories->get($subcategoryId);
            if ($subcategory instanceof GlobalMenuCategory && $subcategory->parent) {
                return $subcategory->parent;
            }
        }

        $categoryId = (int) ($item->category?->global_category_id ?: $item->masterMenuItem?->global_category_id ?: 0);
        if ($categoryId > 0) {
            $category = $globalCategories->get($categoryId);
            if ($category instanceof GlobalMenuCategory) {
                return $category->parent ?: $category;
            }
        }

        return null;
    }

    private function globalSubcategoryForMenuItem(MenuItem $item, ?Collection $globalCategories = null): ?GlobalMenuCategory
    {
        $globalCategories ??= collect();

        $subcategoryId = (int) ($item->category?->global_subcategory_id ?: $item->masterMenuItem?->global_subcategory_id ?: 0);
        if ($subcategoryId > 0) {
            $subcategory = $globalCategories->get($subcategoryId);
            if ($subcategory instanceof GlobalMenuCategory) {
                return $subcategory->parent_id ? $subcategory : null;
            }
        }

        $categoryId = (int) ($item->category?->global_category_id ?: $item->masterMenuItem?->global_category_id ?: 0);
        if ($categoryId > 0) {
            $category = $globalCategories->get($categoryId);
            if ($category instanceof GlobalMenuCategory && $category->parent_id) {
                return $category;
            }
        }

        return null;
    }

    private function resolveDynamicSection(HomeSection $section): ?array
    {
        if ($this->shouldResolveAsGrocerySubcategoryProducts($section)) {
            return $this->resolveDynamicSubcategoryProductsSection($section);
        }

        $target = $this->contentTarget($section);
        if ($this->isStoreProductSwitchableSection($section) && $target !== 'auto') {
            return $target === 'products'
                ? $this->resolvePopularDishesSection($section)
                : $this->resolveRestaurantSectionWithDefaultScope(
                    $section,
                    $this->storeSectionTypeFor($section),
                    $this->restaurantGridDefaultScope($section)
                );
        }

        return match ($section->section_type) {
            'banner_carousel' => $this->resolveBannerSection($section),
            'hero_banner' => $this->resolveHeroSection($section),
            'restaurant_grid' => $this->resolveRestaurantSection($section),
            'cuisine_grid' => $this->resolveCuisineSection($section),
            'custom_section' => $this->resolveGenericSection($section),
            'featured_restaurants' => $this->resolveRestaurantSectionWithDefaultScope($section, 'featured_restaurants', 'featured'),
            'recommended_for_you' => $this->resolveRecommendedForYouSection($section),
            'nearby_restaurants' => $this->resolveClientFeedSection($section, 'nearby_restaurants'),
            'popular_restaurants' => $this->resolveRestaurantSectionWithDefaultScope($section, 'popular_restaurants', 'top_rated'),
            'new_arrivals' => $this->resolveRestaurantSectionWithDefaultScope($section, 'new_arrivals', 'latest'),
            'trending_near_you' => $this->resolveRestaurantSectionWithDefaultScope($section, 'trending_near_you', 'most_ordered'),
            'popular_dishes',
            'popular_items',
            'recommended_items',
            'best_sellers',
            'product_shelf',
            'product_shelves',
            'product_rail',
            'product_grid',
            'product_scroller',
            'product_shelf_grid',
            'product_shelf_scroller',
            'shelf_products',
            'menu_items',
            'featured_products',
            'featured_items',
            'products_for_you' => $this->resolvePopularDishesSection($section),
            'best_deals_rail' => $this->resolveBestDealsRailSection($section),
            'price_filter_cards' => $this->resolvePriceFilterCardsSection($section),
            'discount_promo_cards' => $this->resolveDiscountPromoCardsSection($section),
            'admin_offers' => $this->resolveAdminOffersSection($section),
            'home_promo' => $this->resolveHomePromoSection($section),
            'promo_banner' => $this->resolvePromoBannerSection($section),
            'shop_by_brand' => $this->resolveBrandSection($section),
            'max_saver' => $this->resolveMaxSaverSection($section),
            'saver_pass' => $this->resolveSaverPassSection($section),
            'order_again' => $this->resolveOrderAgainSection($section),
            'benefits_strip' => $this->resolveBenefitsStripSection($section),
            'prescription_banner' => $this->resolvePrescriptionBannerSection($section),
            'flash_sale' => $this->resolveFlashSaleSection($section),
            default => $this->resolveGenericSection($section),
        };
    }

    /**
     * A product shelf with a countdown. The products are picked like any shelf (manual products, or a category filter, or the
     * automatic popular list); the timer counts down to the section's own "ends at", and the section disappears once that
     * passes (HomeSection::isLive), so the admin schedules a sale with starts_at / ends_at.
     */
    private function resolveFlashSaleSection(HomeSection $section): ?array
    {
        $configuration = $section->configuration ?? [];
        $hasCategories = ! empty($configuration['global_category_ids']);
        $hasProducts = ! empty($configuration['menu_item_ids']);

        $resolved = null;
        if ($section->data_source === 'manual' || $hasCategories || $hasProducts) {
            $resolved = ($hasProducts ? $this->resolveMenuItemSection($section, 'popular_dishes') : null)
                ?? ($hasCategories ? $this->resolveMenuItemCategorySection($section, 'popular_dishes') : null);
        }
        $resolved ??= $this->resolveAutoPopularDishesSection($section);

        if ($resolved === null) {
            return null;
        }

        $accent = (string) ($configuration['background_color'] ?? '');

        $badge = (string) ($configuration['badge_text'] ?? '');

        return array_merge($resolved, [
            'type' => 'flash_sale',
            'configuration' => [
                'starts_at' => $section->starts_at?->toIso8601String(),
                'ends_at' => $section->ends_at?->toIso8601String(),
                'server_time' => now()->toIso8601String(),
                'accent_color' => preg_match('/^#[0-9a-fA-F]{6}$/', $accent) && strtoupper($accent) !== '#FFFFFF' ? $accent : '#E8431A',
                'badge_text' => in_array($badge, ['', 'LOWER PRICES'], true) ? 'FLASH SALE' : $badge,
            ],
        ]);
    }

    private function resolveBestDealsRailSection(HomeSection $section): ?array
    {
        $configuration = $section->configuration ?? [];
        $limit = max(1, min(24, (int) ($configuration['limit'] ?? 12)));
        $categoryIds = collect($configuration['global_category_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();
        $menuItemIds = collect($configuration['menu_item_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();

        $items = collect();

        // 1. Manual menu item selection
        if ($section->data_source === 'manual' && $menuItemIds->isNotEmpty()) {
            if ($this->hasCustomerLocation()) {
                $query = MenuItem::query()
                    ->whereHas('restaurant', function ($rq) {
                        $rq->where('service_type', $this->serviceType)->where('is_verified', true);
                        $this->applyNearbyRestaurantFilter($rq);
                    })
                    ->whereIn('master_menu_item_id', $menuItemIds->all())
                    ->where('is_available', true)
                    ->where(fn ($q) => $q->where('track_inventory', false)->orWhereNull('track_inventory')->orWhere('stock_quantity', '>', 0))
                    ->where(fn ($b) => $b->whereNull('approval_status')->orWhere('approval_status', 'approved'))
                    ->with(['restaurant', 'brand', 'category', 'masterMenuItem']);

                $found = $query->get()->groupBy('master_menu_item_id');

                $items = $menuItemIds->map(fn ($id) => $found->get($id)?->first())->filter()->values();
            } else {
                $masterItems = MasterMenuItem::query()
                    ->where('service_type', $this->serviceType)
                    ->whereIn('id', $menuItemIds->all())
                    ->where('is_active', true)
                    ->with('brand')
                    ->get()
                    ->keyBy('id');

                $pricesByMasterId = $this->minimumMenuItemsForMasterItems($menuItemIds->all());
                $items = $menuItemIds->map(fn ($id) => $masterItems->get($id))->filter()->values()
                    ->map(fn ($item) => $this->formatHomeMasterMenuItem($item, $pricesByMasterId->get($item->id)));
            }
        }

        // 2. Query deals by category or auto
        if ($items->isEmpty()) {
            if ($this->hasCustomerLocation()) {
                $query = MenuItem::query()
                    ->whereHas('restaurant', function ($rq) {
                        $rq->where('service_type', $this->serviceType)->where('is_verified', true);
                        $this->applyNearbyRestaurantFilter($rq);
                    })
                    ->where('is_available', true)
                    ->where(fn ($q) => $q->where('track_inventory', false)->orWhereNull('track_inventory')->orWhere('stock_quantity', '>', 0))
                    ->where(fn ($b) => $b->whereNull('approval_status')->orWhere('approval_status', 'approved'))
                    ->with(['restaurant', 'brand', 'category', 'masterMenuItem']);

                // Category filtering if category IDs provided
                if ($categoryIds->isNotEmpty()) {
                    $query->where(function ($cq) use ($categoryIds) {
                        $cq->whereIn('category_id', $categoryIds->all())
                            ->orWhereHas('category', fn ($c) => $c->whereIn('global_category_id', $categoryIds->all())->orWhereIn('global_subcategory_id', $categoryIds->all()))
                            ->orWhereHas('masterMenuItem', fn ($m) => $m->whereIn('global_category_id', $categoryIds->all())->orWhereIn('global_subcategory_id', $categoryIds->all()));
                    });
                }

                // Strict deals filter: price > discounted_price > 0
                $deals = (clone $query)
                    ->whereNotNull('discounted_price')
                    ->where('discounted_price', '>', 0)
                    ->whereRaw('price > discounted_price')
                    ->orderByRaw('((price - discounted_price) / price) DESC')
                    ->orderByDesc('total_orders')
                    ->limit($limit)
                    ->get();

                if ($deals->isEmpty() && $categoryIds->isNotEmpty()) {
                    // In category mode, if no items have discount, show bestsellers in category
                    $deals = $query->orderByDesc('is_bestseller')->orderByDesc('total_orders')->limit($limit)->get();
                }

                $items = $deals;
            } else {
                $query = MasterMenuItem::query()
                    ->where('service_type', $this->serviceType)
                    ->where('is_active', true)
                    ->with('brand');

                if ($categoryIds->isNotEmpty()) {
                    $query->where(function ($cq) use ($categoryIds) {
                        $cq->whereIn('global_category_id', $categoryIds->all())
                            ->orWhereIn('global_subcategory_id', $categoryIds->all());
                    });
                }

                $masterList = $query->orderByDesc('updated_at')->limit($limit * 2)->get();
                $pricesByMasterId = $this->minimumMenuItemsForMasterItems($masterList->pluck('id')->all());

                $items = $masterList
                    ->map(fn ($item) => $this->formatHomeMasterMenuItem($item, $pricesByMasterId->get($item->id)))
                    ->values();
            }
        }

        // Format items consistently with deal badges, savings, and units
        $formatted = $items->map(function ($item) {
            if (is_array($item)) {
                $price = (float) ($item['discounted_price'] ?? $item['price'] ?? 0);
                $originalPrice = (isset($item['original_price']) && (float) $item['original_price'] > 0)
                    ? (float) $item['original_price']
                    : (isset($item['discounted_price']) && (float) $item['discounted_price'] < (float) ($item['price'] ?? 0)
                        ? (float) $item['price']
                        : null);

                $hasDiscount = $originalPrice !== null && $originalPrice > $price;
                $saveAmount = $hasDiscount ? round($originalPrice - $price, 2) : (float) ($item['save_amount'] ?? 0);
                $discountPercent = $hasDiscount && $originalPrice > 0 ? (int) round((($originalPrice - $price) / $originalPrice) * 100) : (int) ($item['discount_percentage'] ?? 0);

                $item['price'] = $price;
                $item['original_price'] = $originalPrice;
                $item['discounted_price'] = $hasDiscount ? $price : null;
                $item['save_amount'] = $saveAmount;
                $item['discount_percentage'] = $discountPercent;
                return $item;
            }

            if ($item instanceof MenuItem) {
                return $this->formatHomeMenuItem($item);
            }

            return $item;
        })->filter()->values();

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'best_deals_rail',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => $formatted->isNotEmpty(),
            'strict_items' => true,
            'items' => $formatted->all(),
            'style' => $this->sectionStyle($section),
        ];
    }

    private function resolvePriceFilterCardsSection(HomeSection $section): ?array
    {
        $cards = collect($section->configuration['cards'] ?? [])
            ->filter(fn ($card) => is_array($card))
            ->map(function (array $card) {
                $image = $card['image'] ?? null;

                return [
                    'title' => (string) ($card['title'] ?? 'SHOP FOR'),
                    'price_range_label' => (string) ($card['price_range_label'] ?? ''),
                    'subtitle' => (string) ($card['subtitle'] ?? ''),
                    'min_price' => isset($card['min_price']) && $card['min_price'] !== '' ? (float) $card['min_price'] : null,
                    'max_price' => isset($card['max_price']) && $card['max_price'] !== '' ? (float) $card['max_price'] : null,
                    'category_id' => isset($card['category_id']) && $card['category_id'] !== '' ? (int) $card['category_id'] : null,
                    'bg_color' => (string) ($card['bg_color'] ?? '#FFFBEB'),
                    'image' => $image,
                    'image_url' => $this->resolveStoredOrAbsoluteImage($image),
                ];
            })
            ->values();

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'price_filter_cards',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => $cards->isNotEmpty(),
            'strict_items' => true,
            'items' => $cards->all(),
            'style' => $this->sectionStyle($section),
        ];
    }

    private function resolveDiscountPromoCardsSection(HomeSection $section): ?array
    {
        $cards = collect($section->configuration['cards'] ?? [])
            ->filter(fn ($card) => is_array($card))
            ->map(function (array $card) {
                $image = $card['image'] ?? null;

                return [
                    'headline' => (string) ($card['headline'] ?? '50% OFF'),
                    'subtitle' => (string) ($card['subtitle'] ?? ''),
                    'min_discount' => isset($card['min_discount']) && $card['min_discount'] !== '' ? (float) $card['min_discount'] : 0.0,
                    'bg_color' => (string) ($card['bg_color'] ?? '#7C3AED'),
                    'promo_id' => ! empty($card['promo_id']) ? (string) $card['promo_id'] : null,
                    'home_promo_id' => isset($card['home_promo_id']) ? (int) $card['home_promo_id'] : null,
                    'category_id' => isset($card['category_id']) && $card['category_id'] !== '' ? (int) $card['category_id'] : null,
                    'image' => $image,
                    'image_url' => $this->resolveStoredOrAbsoluteImage($image),
                ];
            })
            ->values();

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'discount_promo_cards',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => $cards->isNotEmpty(),
            'strict_items' => true,
            'items' => $cards->all(),
            'style' => $this->sectionStyle($section),
        ];
    }

    private function resolveMaxSaverSection(HomeSection $section): ?array
    {
        $config = $section->configuration ?? [];
        $minSpend = (int) ($config['min_spend'] ?? 499);
        $badgeText = (string) ($config['badge_text'] ?? 'LOWER PRICES');
        $headline = (string) ($config['headline'] ?? ($section->title ?: 'MAXXSAVER'));
        $conditionText = (string) ($config['condition_text'] ?? "when you shop for ₹{$minSpend} or more");
        $buttonText = (string) ($config['button_text'] ?? 'Explore Now');
        $gradientStart = (string) ($config['gradient_start'] ?? '#8AE88B');
        $gradientEnd = (string) ($config['gradient_end'] ?? '#16A34A');
        $tickerBgColor = (string) ($config['ticker_bg_color'] ?? '#D6F0E0');
        $categoryId = isset($config['category_id']) && $config['category_id'] !== '' ? (int) $config['category_id'] : null;

        // Real catalogue products: admin maps `product_ids` (restaurant menu
        // items) - or, for mastered catalogues, `menu_item_ids` (master ids).
        // The deal price is the product's live discounted price, or an override.
        $overrides = collect($config['deal_prices'] ?? [])
            ->mapWithKeys(fn ($v, $k) => [(int) $k => (float) $v]);

        $productIds = collect($config['product_ids'] ?? [])
            ->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $masterIds = collect($config['menu_item_ids'] ?? [])
            ->map(fn ($id) => (int) $id)->filter()->unique()->values();

        $deals = collect();

        if ($productIds->isNotEmpty()) {
            $items = $this->orderableMenuItems($productIds->all());
            $deals = $productIds
                ->map(function (int $id) use ($items, $overrides) {
                    $menuItem = $items->get($id);
                    if ($menuItem === null) {
                        return null;
                    }
                    $mrp = round((float) $menuItem->price, 2);
                    $deal = $overrides->has($id)
                        ? round($overrides->get($id), 2)
                        : round((float) $menuItem->getFinalPriceAttribute(), 2);
                    if ($deal <= 0) {
                        return null;
                    }

                    return $this->maxSaverDealRow($menuItem, $mrp, min($deal, $mrp > 0 ? $mrp : $deal));
                })
                ->filter()->values();
        } elseif ($masterIds->isNotEmpty()) {
            $masters = MasterMenuItem::query()
                ->whereIn('id', $masterIds->all())
                ->where('service_type', $this->serviceType)
                ->where('is_active', true)
                ->get()->keyBy('id');
            $cheapest = $this->minimumMenuItemsForMasterItems($masterIds->all());

            $deals = $masterIds
                ->map(function (int $masterId) use ($masters, $cheapest, $overrides) {
                    $master = $masters->get($masterId);
                    $menuItem = $cheapest->get($masterId);
                    if ($master === null || $menuItem === null) {
                        return null;
                    }
                    $mrp = round((float) $menuItem->price, 2);
                    $deal = $overrides->has($masterId)
                        ? round($overrides->get($masterId), 2)
                        : round((float) $menuItem->getFinalPriceAttribute(), 2);
                    if ($deal <= 0) {
                        return null;
                    }

                    return $this->maxSaverDealRow($menuItem, $mrp, min($deal, $mrp > 0 ? $mrp : $deal), $master->name);
                })
                ->filter()->values();
        }

        // Admin has not mapped any real deal products yet - hide the section.
        if ($deals->isEmpty()) {
            return null;
        }

        $style = array_merge($this->sectionStyle($section), [
            'min_spend' => $minSpend,
            'badge_text' => $badgeText,
            'headline' => $headline,
            'condition_text' => $conditionText,
            'button_text' => $buttonText,
            'gradient_start' => $gradientStart,
            'gradient_end' => $gradientEnd,
            'ticker_bg_color' => $tickerBgColor,
            'category_id' => $categoryId,
        ]);

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'max_saver',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => true,
            'strict_items' => true,
            'items' => $deals->all(),
            'style' => $style,
            'configuration' => [
                'min_spend' => $minSpend,
                'badge_text' => $badgeText,
                'headline' => $headline,
                'condition_text' => $conditionText,
                'button_text' => $buttonText,
                'gradient_start' => $gradientStart,
                'gradient_end' => $gradientEnd,
                'ticker_bg_color' => $tickerBgColor,
                'category_id' => $categoryId,
                'deals' => $deals->all(),
            ],
        ];
    }

    private function resolveSaverPassSection(HomeSection $section): ?array
    {
        // Delegates to the real subscription plan resolver: covered products,
        // their live prices and the locked pass prices all come from the catalog.
        $plan = app(\App\Services\SaverPassService::class)->planFromSection($section);

        // No plan (no price or no mapped covered products) - hide the section.
        if ($plan === null) {
            return null;
        }

        $userId = (int) (auth()->id() ?? 0);
        $pass = $userId > 0
            ? app(\App\Services\SaverPassService::class)->activePass($userId)
            : null;

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'saver_pass',
            'title' => $plan['pass_title'],
            'subtitle' => $plan['pass_tagline'],
            'enabled' => true,
            'strict_items' => true,
            'items' => $plan['staple_items'],
            'style' => $this->sectionStyle($section),
            'configuration' => [
                'pass_title' => $plan['pass_title'],
                'pass_tagline' => $plan['pass_tagline'],
                'pass_price' => $plan['pass_price'],
                'price_amount' => $plan['price_amount'],
                'duration_days' => $plan['duration_days'],
                'button_text' => $plan['button_text'],
                'staple_items' => $plan['staple_items'],
                'pass_active' => $pass?->isCurrentlyActive() ?? false,
                'pass_expires_at' => $pass?->expires_at?->toIso8601String(),
            ],
        ];
    }

    private function resolveOrderAgainSection(HomeSection $section): ?array
    {
        $config = $section->configuration ?? [];
        $title = $section->title ?: 'Order again';
        $subtitle = $section->subtitle ?: '';
        $limit = max(1, min(12, (int) ($config['limit'] ?? 6)));

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'order_again',
            'title' => $title,
            'subtitle' => $subtitle,
            'enabled' => true,
            'client_feed' => true,
            'strict_items' => false,
            'items' => [],
            'style' => $this->sectionStyle($section),
            'configuration' => [
                'limit' => $limit,
            ],
        ];
    }

    private function resolveBenefitsStripSection(HomeSection $section): ?array
    {
        $config = $section->configuration ?? [];
        $benefits = collect($config['benefits'] ?? [])
            ->filter(fn ($b) => is_array($b) && ! empty($b['title']))
            ->map(fn ($b) => [
                'icon' => (string) ($b['icon'] ?? 'bolt_rounded'),
                'title' => (string) $b['title'],
                'subtitle' => (string) ($b['subtitle'] ?? ''),
            ])
            ->values();

        // Admin-configured copy only - hide the strip when nothing is set up.
        if ($benefits->isEmpty()) {
            return null;
        }

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'benefits_strip',
            'title' => $section->title ?: 'Trust & Benefits',
            'subtitle' => $section->subtitle ?: '',
            'enabled' => true,
            'strict_items' => true,
            'items' => $benefits->all(),
            'style' => $this->sectionStyle($section),
            'configuration' => [
                'benefits' => $benefits->all(),
            ],
        ];
    }

    private function resolvePrescriptionBannerSection(HomeSection $section): ?array
    {
        $config = $section->configuration ?? [];
        $title = trim((string) $section->title);

        // Admin-configured copy only - hide the banner until a headline is set.
        if ($title === '') {
            return null;
        }

        $backgroundImage = $config['background_image'] ?? null;

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'prescription_banner',
            'title' => $title,
            'subtitle' => (string) ($section->subtitle ?? ''),
            'enabled' => true,
            'strict_items' => true,
            'items' => [],
            'style' => $this->sectionStyle($section),
            'configuration' => [
                'badge_text' => (string) ($config['badge_text'] ?? ''),
                'button_text' => (string) ($config['button_text'] ?? ''),
                'gradient_start' => (string) ($config['gradient_start'] ?? ''),
                'gradient_end' => (string) ($config['gradient_end'] ?? ''),
                'image' => is_string($backgroundImage) && $backgroundImage !== ''
                    ? MediaStorage::url($backgroundImage)
                    : null,
            ],
        ];
    }

    private function resolveGenericSection(HomeSection $section): ?array
    {
        $configuration = $section->configuration ?? [];
        $target = $this->contentTarget($section);

        if ($target === 'products') {
            return $this->resolvePopularDishesSection($section);
        }

        if ($target === 'stores') {
            $items = $this->resolveRestaurantFeed($section, 'featured');

            return [
                'token' => 'home_section:'.$section->id,
                'type' => 'restaurant_grid',
                'title' => $section->title,
                'subtitle' => $section->subtitle,
                'enabled' => $items !== null,
                'items' => $items?->values()->all() ?? [],
                'style' => $this->sectionStyle($section),
            ];
        }

        if (! empty($configuration['menu_item_ids'])) {
            return $this->resolveMenuItemSection($section, 'popular_dishes');
        }

        if (! empty($configuration['global_category_ids']) || ! empty($configuration['cuisine_ids'])) {
            return $this->resolveCuisineSection($section);
        }

        if (! empty($configuration['restaurant_ids']) || $section->data_source === 'auto') {
            $items = $this->resolveRestaurantFeed($section, 'featured');

            return [
                'token' => 'home_section:'.$section->id,
                'type' => 'restaurant_grid',
                'title' => $section->title,
                'subtitle' => $section->subtitle,
                'enabled' => $items !== null,
                'items' => $items?->values()->all() ?? [],
                'style' => $this->sectionStyle($section),
            ];
        }

        if (! empty($configuration['banner_ids'])) {
            return $this->resolveBannerSection($section);
        }

        if (! empty($configuration['hero_media'])) {
            return $this->resolveHeroSection($section);
        }

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'restaurant_grid',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => false,
            'items' => [],
            'style' => $this->sectionStyle($section),
        ];
    }

    private function contentTarget(HomeSection $section): string
    {
        $target = (string) data_get($section->configuration ?? [], 'content_target', 'auto');

        return in_array($target, ['auto', 'stores', 'products'], true) ? $target : 'auto';
    }

    private function isStoreProductSwitchableSection(HomeSection $section): bool
    {
        return in_array($section->section_type, [
            'custom_section',
            'restaurant_grid',
            'featured_restaurants',
            'recommended_for_you',
            'nearby_restaurants',
            'popular_restaurants',
            'new_arrivals',
            'trending_near_you',
            'popular_dishes',
            'popular_items',
            'recommended_items',
            'best_sellers',
            'product_shelf',
            'product_shelves',
            'product_rail',
            'product_grid',
            'product_scroller',
            'product_shelf_grid',
            'product_shelf_scroller',
            'shelf_products',
            'menu_items',
            'featured_products',
            'featured_items',
            'products_for_you',
        ], true);
    }

    private function storeSectionTypeFor(HomeSection $section): string
    {
        return in_array($section->section_type, [
            'restaurant_grid',
            'featured_restaurants',
            'recommended_for_you',
            'nearby_restaurants',
            'popular_restaurants',
            'new_arrivals',
            'trending_near_you',
        ], true)
            ? $section->section_type
            : 'restaurant_grid';
    }

    private function resolveRestaurantSectionWithDefaultScope(
        HomeSection $section,
        string $type,
        string $defaultScope
    ): ?array {
        $resolved = $this->resolveRestaurantFeed($section, $defaultScope);
        if ($resolved === null) {
            return null;
        }

        return [
            'token' => 'home_section:'.$section->id,
            'type' => $type,
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => true,
            'items' => $resolved->values()->all(),
            'style' => $this->sectionStyle($section),
        ];
    }

    private function resolveClientFeedSection(HomeSection $section, string $type): ?array
    {
        return [
            'token' => 'home_section:'.$section->id,
            'type' => $type,
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => true,
            'client_feed' => true,
            'items' => [],
            'style' => $this->sectionStyle($section),
        ];
    }

    private function resolvePopularDishesSection(HomeSection $section): ?array
    {
        if ($section->data_source !== 'manual') {
            return $this->resolveAutoPopularDishesSection($section);
        }

        return $this->resolveMenuItemSection($section, 'popular_dishes')
            ?? $this->resolveMenuItemCategorySection($section, 'popular_dishes')
            ?? $this->resolveClientFeedSection($section, 'popular_dishes');
    }

    private function resolveAutoPopularDishesSection(HomeSection $section): array
    {
        $configuration = $section->configuration ?? [];
        $limit = max(1, min(24, (int) ($configuration['limit'] ?? 10)));

        if ($this->deliveryZoneOnly && ! $this->hasCustomerLocation()) {
            return [
                'token' => 'home_section:'.$section->id,
                'type' => 'popular_dishes',
                'title' => $section->title,
                'subtitle' => $section->subtitle,
                'enabled' => false,
                'strict_items' => true,
                'items' => [],
                'style' => $this->sectionStyle($section),
            ];
        }

        if (! $this->hasCustomerLocation()) {
            $categoryIds = collect($configuration['global_category_ids'] ?? [])
                ->map(fn ($id) => (int) $id)
                ->filter()
                ->values();
            $itemsQuery = MasterMenuItem::query()
                ->where('service_type', $this->serviceType)
                ->where('is_active', true)
                ->with('brand')
                ->orderByDesc('updated_at')
                ->orderBy('category_name')
                ->orderBy('subcategory_name')
                ->orderBy('name');
            if ($categoryIds->isNotEmpty()) {
                $itemsQuery->where(function ($query) use ($categoryIds): void {
                    $query->whereIn('global_category_id', $categoryIds->all())
                        ->orWhereIn('global_subcategory_id', $categoryIds->all());
                });
            }
            if (in_array($configuration['item_flag'] ?? null, ['is_new', 'is_bestseller', 'is_recommended'], true)) {
                $itemsQuery->where($configuration['item_flag'], true);
            }
            $items = $itemsQuery->limit($limit)->get();
            $pricesByMasterId = $this->minimumMenuItemsForMasterItems($items->pluck('id')->all());

            return [
                'token' => 'home_section:'.$section->id,
                'type' => 'popular_dishes',
                'title' => $section->title,
                'subtitle' => $section->subtitle,
                'enabled' => $items->isNotEmpty(),
                'strict_items' => true,
                'items' => $items
                    ->map(fn (MasterMenuItem $item) => $this->formatHomeMasterMenuItem($item, $pricesByMasterId->get($item->id)))
                    ->values()
                    ->all(),
                'style' => $this->sectionStyle($section),
            ];
        }

        $query = MenuItem::query()
            ->whereHas('restaurant', fn ($restaurantQuery) => $restaurantQuery->where('service_type', $this->serviceType))
            ->where('is_available', true)
            ->where(function ($query) {
                $query->where('track_inventory', false)
                    ->orWhereNull('track_inventory')
                    ->orWhere('stock_quantity', '>', 0);
            })
            ->where(function ($builder) {
                $builder->whereNull('approval_status')
                    ->orWhere('approval_status', 'approved');
            })
            ->whereHas('restaurant', function ($builder) {
                $builder->where('is_verified', true);
                if ($this->hasCustomerLocation()) {
                    $this->applyNearbyRestaurantFilter($builder);
                }
            })
            ->with(['restaurant', 'brand', 'category', 'masterMenuItem'])
            ->orderByDesc('total_orders')
            ->orderByDesc('is_bestseller')
            ->orderByDesc('is_recommended')
            ->orderByDesc('rating');

        // Optional curation for a shelf: one category ("Top picks in Mobiles") and/or one flag ("New arrivals").
        // These keys are new, so existing sections behave exactly as before.
        $shelfCategoryIds = collect($configuration['shelf_global_category_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->values();
        if ($shelfCategoryIds->isNotEmpty()) {
            $query->whereHas('category', function ($category) use ($shelfCategoryIds) {
                $category->whereIn('global_category_id', $shelfCategoryIds->all())
                    ->orWhereIn('global_subcategory_id', $shelfCategoryIds->all());
            });
        }
        if (in_array($configuration['item_flag'] ?? null, ['is_new', 'is_bestseller', 'is_recommended'], true)) {
            $query->where($configuration['item_flag'], true);
        }

        $items = $query
            ->limit($limit * 3)
            ->get()
            ->take($limit)
            ->values();

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'popular_dishes',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => $items->isNotEmpty(),
            'strict_items' => true,
            'items' => $items->map(fn (MenuItem $item) => $this->formatHomeMenuItem($item))->all(),
            'style' => $this->sectionStyle($section),
        ];
    }

    private function resolveRecommendedForYouSection(HomeSection $section): ?array
    {
        $restaurants = $this->resolveRestaurantFeed($section, 'featured');

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'recommended_for_you',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => $restaurants !== null && $restaurants->isNotEmpty(),
            'strict_items' => true,
            'items' => $restaurants?->values()->all() ?? [],
            'style' => $this->sectionStyle($section),
        ];
    }

    private function resolveMenuItemCategorySection(HomeSection $section, string $type): ?array
    {
        $configuration = $section->configuration ?? [];
        $categoryIds = collect($configuration['global_category_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->values();

        if ($categoryIds->isEmpty()) {
            return null;
        }

        if (! $this->hasCustomerLocation()) {
            return [
                'token' => 'home_section:'.$section->id,
                'type' => $type,
                'title' => $section->title,
                'subtitle' => $section->subtitle,
                'enabled' => true,
                'strict_items' => true,
                'items' => [],
                'style' => $this->sectionStyle($section),
            ];
        }

        $globalCategories = GlobalMenuCategory::query()
            ->where('service_type', $this->serviceType)
            ->with('parent')
            ->whereIn('id', $categoryIds->all())
            ->get()
            ->keyBy('id');

        $selected = $categoryIds
            ->map(fn (int $id) => $globalCategories->get($id))
            ->filter()
            ->values();

        if ($selected->isEmpty()) {
            return null;
        }

        $matchesGlobalSelection = function ($query) use ($selected) {
            $query->where(function ($builder) use ($selected) {
                foreach ($selected as $category) {
                    if ($category->parent_id && $category->parent) {
                        $builder->orWhere(function ($nested) use ($category) {
                            $nested->where('category_name', $category->parent->name)
                                ->where('subcategory_name', $category->name);
                        });
                    } else {
                        $builder->orWhere('category_name', $category->name);
                    }
                }
            });
        };
        $matchesStoreCategorySelection = function ($query) use ($selected) {
            $query->where(function ($builder) use ($selected) {
                foreach ($selected as $category) {
                    if ($category->parent_id && $category->parent) {
                        $builder->orWhere('global_subcategory_id', $category->id)
                            ->orWhere(function ($nested) use ($category) {
                                $nested->where('global_category_id', $category->parent_id)
                                    ->where('name', $category->name);
                            })
                            ->orWhere('global_category_id', $category->id);
                    } else {
                        $builder->orWhere('global_category_id', $category->id)
                            ->orWhere(function ($nested) use ($category) {
                                $nested->where('name', $category->name)
                                    ->orWhere('name', 'like', $category->name.' / %')
                                    ->orWhere('name', 'like', $category->name.' > %');
                            });
                    }
                }
            });
        };

        if ($this->hasCustomerLocation()) {
            $items = MenuItem::query()
                ->whereHas('restaurant', fn ($restaurantQuery) => $restaurantQuery->where('service_type', $this->serviceType))
                ->where('is_available', true)
                ->where(function ($query) {
                    $query->where('track_inventory', false)
                        ->orWhereNull('track_inventory')
                        ->orWhere('stock_quantity', '>', 0);
                })
                ->where(function ($query) {
                    $query->whereNull('approval_status')
                        ->orWhere('approval_status', 'approved');
                })
                ->where(function ($itemQuery) use ($matchesGlobalSelection, $matchesStoreCategorySelection) {
                    $itemQuery->whereHas('masterMenuItem', $matchesGlobalSelection)
                        ->orWhereHas('category', $matchesStoreCategorySelection);
                })
                ->whereHas('restaurant', function ($query) {
                    $query->where('is_verified', true);
                    $this->applyNearbyRestaurantFilter($query);
                })
                ->with(['restaurant', 'brand', 'category', 'masterMenuItem'])
                ->orderByDesc('is_bestseller')
                ->orderByDesc('is_recommended')
                ->orderByDesc('rating')
                ->limit(max(1, min(24, (int) (($section->configuration ?? [])['limit'] ?? 8))))
                ->get();

            return [
                'token' => 'home_section:'.$section->id,
                'type' => $type,
                'title' => $section->title,
                'subtitle' => $section->subtitle,
                'enabled' => $items->isNotEmpty(),
                'strict_items' => true,
                'items' => $items->map(fn (MenuItem $item) => $this->formatHomeMenuItem($item))->values()->all(),
                'style' => $this->sectionStyle($section),
            ];
        }

        $items = MasterMenuItem::query()
            ->where('service_type', $this->serviceType)
            ->with('brand')
            ->where($matchesGlobalSelection)
            ->where('is_active', true)
            ->orderBy('category_name')
            ->orderBy('subcategory_name')
            ->orderBy('name')
            ->limit(max(1, min(24, (int) (($section->configuration ?? [])['limit'] ?? 8))))
            ->get();
        $pricesByMasterId = $this->minimumMenuItemsForMasterItems($items->pluck('id')->all());

        return [
            'token' => 'home_section:'.$section->id,
            'type' => $type,
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => $items->isNotEmpty(),
            'strict_items' => true,
            'items' => $items->map(function (MasterMenuItem $item) use ($pricesByMasterId) {
                $menuItem = $pricesByMasterId->get($item->id);

                return [
                    'id' => $menuItem?->id ?? $item->id,
                    'master_menu_item_id' => $item->id,
                    'name' => $menuItem?->name ?? $item->name,
                    'image' => $this->resolveStoredOrAbsoluteImage($menuItem?->image ?: $item->image),
                    'image_url' => $this->resolveStoredOrAbsoluteImage($menuItem?->image ?: $item->image),
                    'price' => (float) ($menuItem?->price ?? 0),
                    'discounted_price' => $menuItem?->discounted_price !== null ? (float) $menuItem->discounted_price : null,
                    'restaurant_id' => (int) ($menuItem?->restaurant_id ?? 0),
                    'restaurant_name' => $menuItem?->restaurant?->name ?? $item->category_name ?? 'Global Menu',
                    'brand_id' => $menuItem?->brand_id ?? $item->brand_id,
                    'brand_name' => $menuItem?->brand?->name ?? $item->brand?->name,
                    'brand_image' => $menuItem?->brand?->image_url ?? $item->brand?->image_url,
                    'is_veg' => $menuItem !== null ? (bool) $menuItem->is_veg : $item->food_type === 'veg',
                ];
            })->values()->all(),
            'style' => $this->sectionStyle($section),
        ];
    }

    private function resolveMenuItemSection(HomeSection $section, string $type): ?array
    {
        $configuration = $section->configuration ?? [];
        $ids = collect($configuration['menu_item_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->values();
        if ($ids->isEmpty()) {
            return null;
        }

        if ($this->deliveryZoneOnly && ! $this->hasCustomerLocation()) {
            return [
                'token' => 'home_section:'.$section->id,
                'type' => $type,
                'title' => $section->title,
                'subtitle' => $section->subtitle,
                'enabled' => true,
                'strict_items' => true,
                'items' => [],
                'style' => $this->sectionStyle($section),
            ];
        }

        if ($this->hasCustomerLocation()) {
            $menuItems = MenuItem::query()
                ->whereHas('restaurant', fn ($restaurantQuery) => $restaurantQuery->where('service_type', $this->serviceType))
                ->whereIn('master_menu_item_id', $ids->all())
                ->where('is_available', true)
                ->where(function ($query) {
                    $query->where('track_inventory', false)
                        ->orWhereNull('track_inventory')
                        ->orWhere('stock_quantity', '>', 0);
                })
                ->where(function ($query) {
                    $query->whereNull('approval_status')
                        ->orWhere('approval_status', 'approved');
                })
                ->whereHas('restaurant', function ($query) {
                    $query->where('is_verified', true);
                    $this->applyNearbyRestaurantFilter($query);
                })
                ->with(['restaurant', 'brand', 'category', 'masterMenuItem'])
                ->orderByDesc('is_bestseller')
                ->orderByDesc('is_recommended')
                ->orderByDesc('rating')
                ->get()
                ->groupBy('master_menu_item_id');

            $ordered = $ids
                ->map(fn (int $id) => $menuItems->get($id)?->first())
                ->filter()
                ->values();

            return [
                'token' => 'home_section:'.$section->id,
                'type' => $type,
                'title' => $section->title,
                'subtitle' => $section->subtitle,
                'enabled' => $ordered->isNotEmpty(),
                'strict_items' => true,
                'items' => $ordered
                    ->map(fn (MenuItem $item) => $this->formatHomeMenuItem($item))
                    ->values()
                    ->all(),
                'style' => $this->sectionStyle($section),
            ];
        }

        $items = MasterMenuItem::query()
            ->where('service_type', $this->serviceType)
            ->whereIn('id', $ids->all())
            ->with('brand')
            ->get()
            ->keyBy('id');

        $ordered = $ids->map(fn (int $id) => $items->get($id))->filter()->values();
        $pricesByMasterId = $this->minimumMenuItemsForMasterItems($ids->all());

        return [
            'token' => 'home_section:'.$section->id,
            'type' => $type,
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => $ordered->isNotEmpty(),
            'strict_items' => true,
            'items' => $ordered->map(function (MasterMenuItem $item) use ($pricesByMasterId) {
                $menuItem = $pricesByMasterId->get($item->id);

                return [
                    'id' => $menuItem?->id ?? $item->id,
                    'master_menu_item_id' => $item->id,
                    'name' => $menuItem?->name ?? $item->name,
                    'image' => $this->resolveStoredOrAbsoluteImage($menuItem?->image ?: $item->image),
                    'image_url' => $this->resolveStoredOrAbsoluteImage($menuItem?->image ?: $item->image),
                    'price' => (float) ($menuItem?->price ?? 0),
                    'discounted_price' => $menuItem?->discounted_price !== null ? (float) $menuItem->discounted_price : null,
                    'restaurant_id' => (int) ($menuItem?->restaurant_id ?? 0),
                    'restaurant_name' => $menuItem?->restaurant?->name ?? $item->category_name ?? 'Global Menu',
                    'brand_id' => $menuItem?->brand_id ?? $item->brand_id,
                    'brand_name' => $menuItem?->brand?->name ?? $item->brand?->name,
                    'brand_image' => $menuItem?->brand?->image_url ?? $item->brand?->image_url,
                    'is_veg' => $menuItem !== null ? (bool) $menuItem->is_veg : $item->food_type === 'veg',
                ];
            })->values()->all(),
            'style' => $this->sectionStyle($section),
        ];
    }

    /**
     * Load orderable restaurant menu items by id, keyed by id.
     */
    private function orderableMenuItems(array $ids)
    {
        if (empty($ids)) {
            return collect();
        }

        return MenuItem::query()
            ->whereIn('id', $ids)
            ->where('is_available', true)
            ->where(function ($q) {
                $q->where('track_inventory', false)->orWhereNull('track_inventory')->orWhere('stock_quantity', '>', 0);
            })
            ->where(function ($q) {
                $q->whereNull('approval_status')->orWhere('approval_status', 'approved');
            })
            ->whereHas('restaurant', fn ($q) => $q->where('service_type', $this->serviceType)->where('is_verified', true))
            ->with(['restaurant', 'category', 'masterMenuItem'])
            ->get()
            ->keyBy('id');
    }

    private function maxSaverDealRow(MenuItem $menuItem, float $mrp, float $deal, ?string $name = null): array
    {
        return [
            'id' => (int) $menuItem->id,
            'menu_item_id' => (int) $menuItem->id,
            'master_menu_item_id' => (int) ($menuItem->master_menu_item_id ?? 0),
            'restaurant_id' => (int) $menuItem->restaurant_id,
            'name' => $name ?: ($menuItem->masterMenuItem?->name ?: $menuItem->name),
            'image' => $menuItem->image_url,
            'image_url' => $menuItem->image_url,
            'price' => $mrp,
            'discounted_price' => $deal,
            'mrp' => $mrp,
            'deal' => $deal,
            'deal_price' => $deal,
        ];
    }

    private function minimumMenuItemsForMasterItems(array $masterMenuItemIds)
    {
        return MenuItem::query()
            ->whereHas('restaurant', fn ($restaurantQuery) => $restaurantQuery->where('service_type', $this->serviceType))
            ->whereIn('master_menu_item_id', $masterMenuItemIds)
            ->where('is_available', true)
            ->where(function ($query) {
                $query->where('track_inventory', false)
                    ->orWhereNull('track_inventory')
                    ->orWhere('stock_quantity', '>', 0);
            })
            ->where(function ($query) {
                $query->whereNull('approval_status')
                    ->orWhere('approval_status', 'approved');
            })
            ->whereHas('restaurant', fn ($query) => $query->where('is_verified', true))
            ->with(['restaurant', 'brand', 'category', 'masterMenuItem'])
            ->orderBy('price')
            ->get()
            ->groupBy('master_menu_item_id')
            ->map(fn ($items) => $items->first());
    }

    private function resolveBuiltInHomePromoGridSection(string $token, array $definition): ?array
    {
        $items = HomePromo::query()
            ->where('service_type', $this->serviceType)
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(fn (HomePromo $promo) => $this->homePromoPayload($promo, 60))
            ->filter(fn (array $promo) => ! empty($promo['image_url']))
            ->values();

        return [
            'token' => $token,
            'type' => 'promo_category_grid',
            'title' => $this->builtInTitle($token, $definition),
            'subtitle' => $this->builtInSubtitle($token, $definition),
            'enabled' => $items->isNotEmpty(),
            'strict_items' => true,
            'items' => $items->all(),
            'style' => $this->builtInSectionStyle($token),
        ];
    }
    private function resolveHomePromoSection(HomeSection $section): ?array
    {
        $configuration = $section->configuration ?? [];
        $promoIds = collect($configuration['home_promo_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();
        $cardLimit = max(1, min(24, (int) ($configuration['limit'] ?? 8)));

        $query = HomePromo::query()
            ->where('service_type', $this->serviceType)
            ->where('is_active', true);

        if ($section->data_source === 'manual' && $promoIds->isNotEmpty()) {
            $query->whereIn('id', $promoIds->all());
        }

        $promos = $query
            ->orderBy('display_order')
            ->orderByDesc('id')
            ->get();

        if ($section->data_source === 'manual' && $promoIds->isNotEmpty()) {
            $promos = $promoIds
                ->map(fn (int $id) => $promos->firstWhere('id', $id))
                ->filter()
                ->values();
        }

        $items = $promos
            ->take($cardLimit)
            ->map(fn (HomePromo $promo) => $this->homePromoPayload($promo, 60))
            ->filter(fn (array $promo) => ! empty($promo['image_url']))
            ->values();

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'home_promo',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => $items->isNotEmpty(),
            'strict_items' => true,
            'items' => $items->all(),
            'style' => $this->sectionStyle($section),
        ];
    }

    private function resolvePromoBannerSection(HomeSection $section): ?array
    {
        $configuration = $section->configuration ?? [];
        $background = $this->resolveStoredOrAbsoluteImage($configuration['hero_media'] ?? null);
        $promoIds = collect($configuration['home_promo_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();
        $query = HomePromo::query()
            ->where('service_type', $this->serviceType)
            ->where('is_active', true);

        if ($section->data_source === 'manual') {
            if ($promoIds->isEmpty()) {
                return null;
            }
            $query->whereIn('id', $promoIds->all());
        }

        $promos = $query->orderBy('display_order')->orderByDesc('id')->get();
        if ($section->data_source === 'manual') {
            $byId = $promos->keyBy('id');
            $promos = $promoIds->map(fn (int $id) => $byId->get($id))->filter()->values();
        }

        $items = $promos
            ->take(3)
            ->map(fn (HomePromo $promo) => $this->homePromoPayload($promo, 60))
            ->filter(fn (array $promo) => ! empty($promo['image_url']))
            ->values();

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'promo_banner',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => $background !== null && $items->isNotEmpty(),
            'strict_items' => true,
            'items' => $items->all(),
            'configuration' => [
                'background_image_url' => $background,
                'background_media_type' => $this->heroMediaType($background ?? ''),
            ],
            'style' => $this->sectionStyle($section),
        ];
    }

    private function homePromoPayload(HomePromo $promo, int $productLimit): array
    {
        $products = $this->productsForHomePromo($promo, $productLimit)->values();
        $image = $this->resolveStoredOrAbsoluteImage($promo->promo_image);

        return [
            'id' => $promo->id,
            'name' => $promo->name,
            'title' => $promo->name,
            'image' => $image,
            'image_url' => $image,
            'service_type' => $promo->service_type,
            'category_ids' => array_values(array_map('intval', (array) ($promo->category_ids ?? []))),
            'menu_item_ids' => array_values(array_map('intval', (array) ($promo->menu_item_ids ?? []))),
            'products' => $products->all(),
            'product_count' => $products->count(),
        ];
    }

    private function productsForHomePromo(HomePromo $promo, int $limit): Collection
    {
        $limit = max(8, min(60, $limit));
        $menuItemIds = collect($promo->menu_item_ids ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();
        $categoryIds = collect($promo->category_ids ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();

        if ($menuItemIds->isEmpty() && $categoryIds->isEmpty()) {
            return collect();
        }

        if ($this->hasCustomerLocation()) {
            $query = MenuItem::query()
                ->whereHas('restaurant', fn ($restaurantQuery) => $restaurantQuery->where('service_type', $promo->service_type))
                ->where('is_available', true)
                ->where(function ($query) {
                    $query->where('track_inventory', false)
                        ->orWhereNull('track_inventory')
                        ->orWhere('stock_quantity', '>', 0);
                })
                ->where(function ($query) {
                    $query->whereNull('approval_status')
                        ->orWhere('approval_status', 'approved');
                })
                ->whereHas('restaurant', function ($query) {
                    $query->where('is_verified', true)
                        ;
                    $this->applyNearbyRestaurantFilter($query);
                })
                ->where(function ($query) use ($menuItemIds, $categoryIds) {
                    if ($menuItemIds->isNotEmpty()) {
                        $query->whereIn('master_menu_item_id', $menuItemIds->all());
                    }

                    if ($categoryIds->isNotEmpty()) {
                        $method = $menuItemIds->isNotEmpty() ? 'orWhereHas' : 'whereHas';
                        $query->{$method}('masterMenuItem', function ($masterQuery) use ($categoryIds) {
                            $masterQuery->whereIn('global_category_id', $categoryIds->all())
                                ->orWhereIn('global_subcategory_id', $categoryIds->all());
                        });
                        $query->orWhereHas('category', function ($categoryQuery) use ($categoryIds) {
                            $categoryQuery->whereIn('global_category_id', $categoryIds->all())
                                ->orWhereIn('global_subcategory_id', $categoryIds->all());
                        });
                    }
                })
                ->with(['restaurant', 'brand', 'category', 'masterMenuItem'])
                ->orderByDesc('is_bestseller')
                ->orderByDesc('is_recommended')
                ->orderByDesc('rating')
                ->limit($limit);

            return $query->get()->map(fn (MenuItem $item) => $this->formatHomeMenuItem($item));
        }

        $query = MasterMenuItem::query()
            ->where('service_type', $promo->service_type)
            ->where('is_active', true)
            ->where(function ($query) use ($menuItemIds, $categoryIds) {
                if ($menuItemIds->isNotEmpty()) {
                    $query->whereIn('id', $menuItemIds->all());
                }

                if ($categoryIds->isNotEmpty()) {
                    $method = $menuItemIds->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                    $query->{$method}('global_category_id', $categoryIds->all())
                        ->orWhereIn('global_subcategory_id', $categoryIds->all());
                }
            })
            ->with('brand')
            ->orderByDesc('updated_at')
            ->orderBy('name')
            ->limit($limit)
            ->get();

        $pricesByMasterId = $this->minimumMenuItemsForMasterItems($query->pluck('id')->all());

        return $query->map(fn (MasterMenuItem $item) => $this->formatHomeMasterMenuItem($item, $pricesByMasterId->get($item->id)));
    }
    private function resolveAdminOffersSection(HomeSection $section): ?array
    {
        $configuration = $section->configuration ?? [];
        $promotionIds = collect($configuration['promotion_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->values();

        if ($section->data_source !== 'manual' || $promotionIds->isEmpty()) {
            $promos = Promotion::query()->active()->orderBy('priority')->limit(12)->get();
            if ($promos->isNotEmpty()) {
                $ordered = $promos->map(fn (Promotion $promotion) => $this->promotionPayload($promotion))->values();

                return [
                    'token' => 'home_section:'.$section->id,
                    'type' => 'admin_offers',
                    'title' => $section->title,
                    'subtitle' => $section->subtitle,
                    'enabled' => $ordered->isNotEmpty(),
                    'items' => $ordered->all(),
                    'style' => $this->sectionStyle($section),
                ];
            }

            return $this->resolveClientFeedSection($section, 'admin_offers');
        }


        $promotions = Promotion::query()
            ->active()
            ->whereIn('id', $promotionIds->all())
            ->get()
            ->keyBy('id');

        $orderedPromotions = $promotionIds
            ->map(fn (int $id) => $promotions->get($id))
            ->filter()
            ->map(fn (Promotion $promotion) => $this->promotionPayload($promotion));
        $ordered = $orderedPromotions->values();

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'admin_offers',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => $ordered->isNotEmpty(),
            'items' => $ordered->all(),
            'style' => $this->sectionStyle($section),
        ];
    }

    private function activePromotionDeals(int $limit = 24, array $promotionTypes = []): Collection
    {
        $normalizedTypes = collect($promotionTypes)
            ->map(fn ($type) => strtolower(trim((string) $type)))
            ->filter()
            ->values();

        return app(PromotionEngineService::class)
            ->list([
                'limit' => $normalizedTypes->isNotEmpty() ? max($limit * 4, 40) : $limit,
                'user_id' => auth()->id(),
                'platform' => 'customer_app',
            ])
            ->reject(fn (array $offer) => $this->isScratchOnlyDeal($offer))
            ->when($normalizedTypes->isNotEmpty(), fn (Collection $offers) => $offers
                ->filter(fn (array $offer) => $normalizedTypes->contains(
                    strtolower((string) ($offer['promotion_type'] ?? $offer['reward_type'] ?? ''))
                )))
            ->unique(fn (array $offer) => $offer['display_id'] ?? ('promotion:'.($offer['id'] ?? '0')))
            ->take($limit)
            ->values();
    }

    private function isScratchOnlyDeal(array $offer): bool
    {
        $type = strtolower((string) ($offer['promotion_type'] ?? $offer['reward_type'] ?? data_get($offer, 'rewards.type', '')));
        $title = strtolower((string) ($offer['title'] ?? ''));

        return $type === 'scratch_card'
            || str_contains($type, 'scratch_card')
            || str_starts_with($title, 'scratch reward');
    }

    private function promotionSectionCardMode(string $token): string
    {
        return in_array($token, ['bogo_deals', 'combo_deals'], true)
            ? 'menu_cards'
            : 'promo_cards';
    }

    private function comboGroupPromotionCards(Collection $promotions): Collection
    {
        return $promotions
            ->flatMap(function (array $offer): array {
                $groups = collect(data_get($offer, 'reward_config.combo_groups', data_get($offer, 'rewards.combo_groups', [])))
                    ->filter(fn ($group) => is_array($group))
                    ->values();

                if ($groups->isEmpty()) {
                    return [$offer];
                }

                $menuItems = collect((array) ($offer['menu_items'] ?? []))
                    ->filter(fn ($item) => is_array($item))
                    ->map(fn (array $item) => $item)
                    ->values();
                $itemsById = $menuItems->keyBy(fn (array $item) => (int) ($item['menu_item_id'] ?? $item['id'] ?? 0));
                $cards = [];

                foreach ($groups as $index => $group) {
                    $itemIds = collect((array) ($group['item_ids'] ?? []))
                        ->map(fn ($id) => (int) $id)
                        ->filter()
                        ->unique()
                        ->values();
                    $groupItems = $itemIds
                        ->map(fn (int $id) => $itemsById->get($id))
                        ->filter()
                        ->values();

                    if ($groupItems->count() < 2) {
                        continue;
                    }

                    $actualPrice = (float) ($group['actual_price'] ?? $groupItems->sum(
                        fn (array $item) => (float) ($item['discounted_price'] ?? $item['price'] ?? 0)
                    ));
                    $effectivePrice = (float) ($group['price'] ?? $group['effective_price'] ?? data_get($offer, 'discount_value', 0));
                    if ($effectivePrice <= 0) {
                        $effectivePrice = $actualPrice;
                    }
                    $discountPercent = (float) ($group['discount_percent'] ?? (
                        $actualPrice > 0 ? round((($actualPrice - $effectivePrice) / $actualPrice) * 100, 2) : 0
                    ));
                    $title = trim((string) ($group['name'] ?? '')) ?: ($offer['title'] ?? 'Combo Deal');
                    $subtitle = $groupItems
                        ->map(fn (array $item) => trim((string) ($item['name'] ?? $item['title'] ?? '')))
                        ->filter()
                        ->implode(' + ');
                    $firstImage = $groupItems
                        ->map(fn (array $item) => $item['image_url'] ?? $item['image'] ?? null)
                        ->first(fn ($url) => filled($url));
                    $rewardConfig = (array) ($offer['reward_config'] ?? $offer['rewards'] ?? []);
                    $rewardConfig['value'] = $effectivePrice;
                    $rewardConfig['actual_price'] = $actualPrice;
                    $rewardConfig['discount_percent'] = $discountPercent;
                    $rewardConfig['combo_group'] = $group;
                    $rewardConfig['combo_groups'] = [$group];

                    $cards[] = array_merge($offer, [
                        'source_type' => 'promotion',
                        'card_type' => 'combo_group',
                        'display_id' => ($offer['display_id'] ?? ('promotion:'.($offer['id'] ?? '0'))).':combo_group:'.$index,
                        'title' => $title,
                        'name' => $title,
                        'subtitle' => $subtitle,
                        'description' => $subtitle,
                        'image' => $firstImage ?: ($offer['image'] ?? null),
                        'image_url' => $firstImage ?: ($offer['image_url'] ?? null),
                        'promo_image' => $firstImage ?: ($offer['promo_image'] ?? null),
                        'actual_price' => $actualPrice,
                        'original_price' => $actualPrice,
                        'price' => $effectivePrice,
                        'effective_price' => $effectivePrice,
                        'discount_value' => $effectivePrice,
                        'discount_percent' => $discountPercent,
                        'combo_group_index' => $index,
                        'combo_group' => $group,
                        'reward_config' => $rewardConfig,
                        'rewards' => $rewardConfig,
                        'menu_items' => $groupItems->all(),
                    ]);
                }

                return $cards ?: [$offer];
            })
            ->unique(fn (array $offer) => $offer['display_id'] ?? ('promotion:'.($offer['id'] ?? '0')))
            ->values();
    }

    private function promotionBuiltInDefinitions(): array
    {
        return [
            'bogo_deals' => [
                'title' => 'BOGO Deals',
                'subtitle' => 'Buy more and unlock free items',
                'type' => 'promotion_type_section',
                'source' => 'promotions',
                'promotion_type' => 'bogo',
                'promotion_types' => ['bogo', 'buy_x_get_y', 'buy_2_get_1', 'buy_3_get_1', 'buy_3_get_2'],
                'limit' => 12,
            ],
            'combo_deals' => [
                'title' => 'Combo Deals',
                'subtitle' => 'Best combos at better prices',
                'type' => 'promotion_type_section',
                'source' => 'promotions',
                'promotion_type' => 'combo_deal',
                'promotion_types' => ['combo_deal', 'meal_deal'],
                'limit' => 12,
            ],
            'free_item_offers' => [
                'title' => 'Free Item Offers',
                'subtitle' => 'Order eligible items and get rewards',
                'type' => 'promotion_type_section',
                'source' => 'promotions',
                'promotion_type' => 'free_item',
                'promotion_types' => ['free_item'],
                'limit' => 12,
            ],
            'flash_sale_offers' => [
                'title' => 'Flash Sale',
                'subtitle' => 'Limited-time offers on selected items',
                'type' => 'promotion_type_section',
                'source' => 'promotions',
                'promotion_type' => 'flash_sale',
                'promotion_types' => ['flash_sale'],
                'limit' => 12,
            ],
            'festival_offers' => [
                'title' => 'Festival Offers',
                'subtitle' => 'Seasonal savings and special campaigns',
                'type' => 'promotion_type_section',
                'source' => 'promotions',
                'promotion_type' => 'festival_offer',
                'promotion_types' => ['festival_offer'],
                'limit' => 12,
            ],
            'deals_for_you' => [
                'title' => 'Deals for You',
                'subtitle' => 'All active offers and promotions in one place',
                'type' => 'deals_for_you',
                'source' => 'promotions',
                'limit' => 24,
            ],
        ];
    }

    private function promotionPayload(Promotion $promotion): array
    {
        $reward = $promotion->rewards ?? [];
        $coupon = $promotion->relationLoaded('couponCodes')
            ? $promotion->couponCodes->first()
            : $promotion->couponCodes()->where('is_active', true)->first();

        $type = (string) $promotion->promotion_type;

        return [
            'id' => $promotion->id,
            'source_type' => 'promotion',
            'display_id' => 'promotion:'.$promotion->id,
            'display_mode' => $this->promotionDisplayMode($type),
            'code' => $coupon?->code,
            'coupon_code' => $coupon?->code,
            'title' => $promotion->title,
            'subtitle' => $promotion->description ?? 'Special offer',
            'description' => $promotion->description ?? 'Special offer',
            'image' => $promotion->image_url,
            'promo_image' => $promotion->image_url,
            'promotion_type' => $promotion->promotion_type,
            'reward_type' => $reward['type'] ?? $promotion->promotion_type,
            'reward_config' => $reward,
            'discount_type' => $reward['type'] ?? null,
            'discount_value' => $reward['value'] ?? null,
            'min_order_value' => data_get($promotion->conditions, 'min_order_amount'),
            'min_order_amount' => data_get($promotion->conditions, 'min_order_amount'),
            'max_discount' => $reward['max_discount'] ?? null,
            'usage_limit' => $promotion->total_usage_limit,
            'valid_from' => $promotion->starts_at,
            'valid_to' => $promotion->ends_at,
            'start_date' => $promotion->starts_at,
            'end_date' => $promotion->ends_at,
            'rewards' => $reward,
            'menu_items' => $this->promotionMenuItems($promotion),
            'promotion_categories' => $this->promotionCategories($promotion),
        ];
    }

    private function promotionCategories(Promotion $promotion): array
    {
        $reward = $promotion->rewards ?? [];
        $targets = $promotion->targets ?? [];
        $conditions = $promotion->conditions ?? [];
        $ids = collect([
            ...((array) data_get($reward, 'category_ids', [])),
            ...((array) data_get($reward, 'menu_category_ids', [])),
            ...((array) data_get($targets, 'category_ids', [])),
            ...((array) data_get($targets, 'menu_category_ids', [])),
            ...((array) data_get($conditions, 'contains_category_ids', [])),
            ...((array) data_get($conditions, 'buy_rule.category_ids', [])),
            ...((array) data_get($conditions, 'buy_rule.menu_category_ids', [])),
            ...((array) data_get($reward, 'reward_rule.category_ids', [])),
            ...((array) data_get($reward, 'reward_rule.menu_category_ids', [])),
        ])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $categories = Category::query()
            ->whereIn('id', $ids->all())
            ->get()
            ->keyBy('id');
        $fallbackImages = MenuItem::query()
            ->whereIn('category_id', $ids->all())
            ->whereNotNull('images')
            ->orderByDesc('is_bestseller')
            ->orderByDesc('is_recommended')
            ->get(['id', 'category_id', 'images'])
            ->groupBy('category_id')
            ->map(fn (Collection $items) => $items
                ->map(fn (MenuItem $item) => $item->image_url)
                ->first(fn (?string $url) => filled($url)));

        return $ids
            ->map(fn (int $id) => $categories->get($id))
            ->filter()
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'category_id' => $category->id,
                'name' => $category->name,
                'title' => $category->name,
                'image' => $this->resolveStoredOrAbsoluteImage($category->image) ?: $fallbackImages->get($category->id),
                'image_url' => $this->resolveStoredOrAbsoluteImage($category->image) ?: $fallbackImages->get($category->id),
                'restaurant_id' => $category->restaurant_id,
            ])
            ->values()
            ->all();
    }

    private function promotionMenuItems(Promotion $promotion): array
    {
        $reward = $promotion->rewards ?? [];
        $targets = $promotion->targets ?? [];
        $conditions = $promotion->conditions ?? [];
        $ids = collect([
            ...((array) data_get($reward, 'item_ids', [])),
            ...((array) data_get($reward, 'menu_item_ids', [])),
            ...((array) data_get($targets, 'item_ids', [])),
            ...((array) data_get($targets, 'menu_item_ids', [])),
            ...((array) data_get($conditions, 'contains_item_ids', [])),
            ...((array) data_get($conditions, 'buy_rule.item_ids', [])),
            ...((array) data_get($conditions, 'buy_rule.menu_item_ids', [])),
            ...((array) data_get($reward, 'reward_rule.item_ids', [])),
            ...((array) data_get($reward, 'reward_rule.menu_item_ids', [])),
            data_get($reward, 'free_item_id'),
            data_get($reward, 'item_id'),
            data_get($reward, 'reward_rule.free_item_id'),
            data_get($reward, 'reward_rule.item_id'),
        ])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $items = MenuItem::query()
            ->with('restaurant:id,name')
            ->whereIn('id', $ids->all())
            ->get()
            ->keyBy('id');

        return $ids
            ->map(fn (int $id) => $items->get($id))
            ->filter()
            ->map(fn (MenuItem $item) => [
                'id' => $item->id,
                'menu_item_id' => $item->id,
                'name' => $item->name,
                'description' => $item->description,
                'image' => $item->image_url,
                'image_url' => $item->image_url,
                'price' => (float) $item->price,
                'discounted_price' => $item->discounted_price !== null ? (float) $item->discounted_price : null,
                'restaurant_id' => $item->restaurant_id,
                'restaurant_name' => $item->restaurant?->name,
                'is_veg' => (bool) $item->is_veg,
                'is_combo' => (bool) $item->is_combo,
                'is_reward_item' => (int) data_get($reward, 'free_item_id') === (int) $item->id,
            ])
            ->values()
            ->all();
    }

    private function promotionDisplayMode(string $type): string
    {
        $type = strtolower($type);
        if (str_contains($type, 'combo') || str_contains($type, 'meal')) {
            return 'bundle';
        }

        if ($type === 'bogo' || str_starts_with($type, 'buy_') || str_starts_with($type, 'free_')) {
            return 'item_reward';
        }

        if (str_contains($type, 'item') || str_contains($type, 'category')) {
            return 'item_offer';
        }

        return 'order_offer';
    }

    private function resolveBannerSection(HomeSection $section): ?array
    {
        $configuration = $section->configuration ?? [];
        $limit = max(1, min(12, (int) ($configuration['limit'] ?? 6)));

        $query = Banner::query()
            ->where('is_active', true)
            ->where('banner_type', 'home')
            ->where('banner_placement', 'banner_carousel')
            ->where(function ($builder) {
                $builder->whereNull('service_type')->orWhere('service_type', $this->serviceType);
            })
            ->whereIn('display_platform', [$this->displayPlatform, 'both'])
            ->where(function ($builder) {
                $builder->whereNull('start_date')->orWhere('start_date', '<=', now());
            })
            ->where(function ($builder) {
                $builder->whereNull('end_date')->orWhere('end_date', '>=', now());
            })
            ->orderBy('display_order')
            ->orderByDesc('id');

        if ($section->data_source === 'manual') {
            $bannerIds = collect($configuration['banner_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->values();
            if ($bannerIds->isEmpty()) {
                return null;
            }

            $query->whereIn('id', $bannerIds->all());
        }

        $items = $query->limit($limit)->get();

        if ($section->data_source === 'manual') {
            $ordered = $items->keyBy('id');
            $items = $bannerIds->map(fn (int $id) => $ordered->get($id))->filter()->values();
        }

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'banner_carousel',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => $items->isNotEmpty(),
            'items' => $items,
            'style' => $this->sectionStyle($section),
        ];
    }

    private function resolveHeroSection(HomeSection $section): ?array
    {
        $configuration = $section->configuration ?? [];
        $heroMedia = $this->resolveStoredOrAbsoluteImage($configuration['hero_media'] ?? null);

        if (! $heroMedia) {
            return null;
        }

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'hero_banner',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => true,
            'items' => [[
                'id' => $section->id,
                'title' => $section->title,
                'description' => $section->subtitle,
                'image' => $heroMedia,
                'image_url' => $heroMedia,
                'media_type' => $this->heroMediaType($heroMedia),
                'layout_mode' => 'full_image',
                'image_ratio' => 100,
                'link' => $configuration['hero_link'] ?? null,
                'banner_type' => 'hero',
            ]],
            'style' => $this->sectionStyle($section),
        ];
    }

    private function resolveRestaurantSection(HomeSection $section): ?array
    {
        $items = $this->resolveRestaurantFeed($section, $this->restaurantGridDefaultScope($section));

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'restaurant_grid',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => $items !== null,
            'items' => $items?->values()->all() ?? [],
            'style' => $this->sectionStyle($section),
        ];
    }

    private function restaurantGridDefaultScope(HomeSection $section): string
    {
        $title = mb_strtolower(trim((string) $section->title));
        $subtitle = mb_strtolower(trim((string) ($section->subtitle ?? '')));
        $haystack = trim($title.' '.$subtitle);

        if ($haystack !== '') {
            if (str_contains($haystack, 'popular') || str_contains($haystack, 'top rated')) {
                return 'top_rated';
            }

            if (str_contains($haystack, 'new arrival') || str_contains($haystack, 'latest')) {
                return 'latest';
            }

            if (str_contains($haystack, 'trending') || str_contains($haystack, 'most ordered')) {
                return 'most_ordered';
            }
        }

        return 'featured';
    }

    private function resolveRestaurantFeed(HomeSection $section, string $defaultScope): ?Collection
    {
        $configuration = $section->configuration ?? [];
        $defaultLimit = $section->section_type === 'recommended_for_you' ? 12 : 8;
        $configuredLimit = (int) ($configuration['limit'] ?? $defaultLimit);
        $limit = max(1, min(24, $configuredLimit));

        if ($this->deliveryZoneOnly && ! $this->hasCustomerLocation()) {
            return collect();
        }

        $query = Restaurant::query()
            ->where('service_type', $this->serviceType)
            ->where('is_verified', true)
            ->whereHas('menuItems', function ($itemQuery) {
                $itemQuery
                    ->where('is_available', true)
                    ->where(function ($query) {
                        $query->where('track_inventory', false)
                            ->orWhereNull('track_inventory')
                            ->orWhere('stock_quantity', '>', 0);
                    })
                    ->where(function ($query) {
                        $query->whereNull('approval_status')
                            ->orWhere('approval_status', 'approved');
                    });
            })
            ->with('owner')
            ->withCount('orders');

        if ($section->data_source === 'manual') {
            $restaurantIds = collect($configuration['restaurant_ids'] ?? [])
                ->map(fn ($id) => (int) $id)
                ->filter()
                ->values();

            if ($restaurantIds->isEmpty()) {
                return null;
            }

            $query->whereIn('id', $restaurantIds->all());
        } else {
            match ($configuration['restaurant_scope'] ?? $defaultScope) {
                'top_rated' => $query->orderByDesc('rating')->orderByDesc('total_ratings'),
                'latest' => $query->latest(),
                'most_ordered' => $query->orderByDesc('orders_count')->orderByDesc('rating'),
                'pure_veg' => $query->where('is_pure_veg', true)->orderByDesc('rating'),
                'open_now' => $query->where('is_open', true)->orderByDesc('rating'),
                default => $query
                    ->where('is_featured', true)
                    ->where(function ($builder) {
                        $builder->whereNull('ad_expiry')->orWhere('ad_expiry', '>=', now());
                    })
                    ->orderByDesc('rating'),
            };
        }

        if ($this->hasCustomerLocation()) {
            $query->nearby(
                $this->customerLatitude,
                $this->customerLongitude,
                $this->deliveryRadius
            );
        }

        $restaurants = $query->limit($limit)->get();

        if ($section->data_source === 'manual') {
            $orderedRestaurants = $restaurants->keyBy('id');
            $restaurants = $restaurantIds
                ->map(fn (int $id) => $orderedRestaurants->get($id))
                ->filter()
                ->values();
        }

        return $restaurants->map(function (Restaurant $restaurant) {
            $minimumMenuPrice = $restaurant->amountForOne();
            $etaDistance = isset($restaurant->distance) ? round((float) $restaurant->distance, 2) : null;
            $travelMinutes = $etaDistance !== null
                ? max(5, (int) ceil(($etaDistance / 25) * 60))
                : null;
            $etaMinutes = $travelMinutes !== null
                ? max(1, (int) ($restaurant->order_lead_time ?? 20)) + $travelMinutes
                : null;
            $isNearAndFast = $etaMinutes !== null
                && $etaDistance !== null
                && $etaMinutes <= 30
                && $etaDistance <= 5;
            $menuItems = $restaurant->menuItems()
                ->where('is_available', true)
                ->where(function ($query) {
                    $query->whereNull('approval_status')
                        ->orWhere('approval_status', 'approved');
                })
                ->orderByDesc('is_recommended')
                ->orderByDesc('is_bestseller')
                ->orderByDesc('rating')
                ->limit(18)
                ->get()
                ->filter(fn (MenuItem $item) => filled($item->image))
                ->take(6)
                ->values();

            return [
            'id' => $restaurant->id,
            'name' => $restaurant->name,
            'service_type' => $restaurant->service_type,
            'entity_type' => $restaurant->service_type === 'grocery' ? 'store' : 'restaurant',
            'image' => MediaStorage::url($restaurant->banner_image ?: $restaurant->logo_image),
            'banner_image' => MediaStorage::url($restaurant->banner_image),
            'logo_image' => MediaStorage::url($restaurant->logo_image),
            'cuisine' => $restaurant->cuisine_text ?: 'Various cuisines',
            'cuisine_text' => $restaurant->cuisine_text ?: 'Various cuisines',
            'cuisine_names' => $restaurant->cuisine_names,
            'rating' => $restaurant->rating ?? 0,
            'total_ratings' => $restaurant->total_ratings ?? 0,
            'delivery_time' => $etaMinutes ?? ($restaurant->delivery_time ?? 30),
            'eta_minutes' => $etaMinutes,
            'eta_range' => $this->buildLocalEtaRange($etaMinutes),
            'travel_minutes' => $travelMinutes,
            'travel_distance_km' => $etaDistance,
            'eta_source' => $etaDistance !== null ? 'fallback_haversine' : null,
            'is_near_and_fast' => $isNearAndFast,
            'delivery_fee' => $this->deliveryFeeForRestaurant($restaurant),
            'min_order_amount' => (float) ($restaurant->min_order_amount ?? 0),
            'minimum_menu_price' => $minimumMenuPrice,
            'amount_for_one' => $minimumMenuPrice,
            'menu_items' => $menuItems->map(fn (MenuItem $item) => $this->formatHomeMenuItem($item))->values()->all(),
            'is_open' => (bool) $restaurant->is_open,
            'is_open_now' => $restaurant->isOpenNow(),
            'next_opening_time' => optional($restaurant->getNextOpeningTime())->toIso8601String(),
            'next_opening_label' => $restaurant->getNextOpeningLabel(),
            'is_featured' => (bool) $restaurant->is_featured,
            'is_pure_veg' => (bool) $restaurant->is_pure_veg,
            'orders_count' => (int) ($restaurant->orders_count ?? 0),
            'distance' => isset($restaurant->distance) ? round((float) $restaurant->distance, 2) : null,
            'created_at' => optional($restaurant->created_at)?->toIso8601String(),
            ];
        });
    }

    private function verifiedStoreIdsQuery(string $serviceType)
    {
        return Restaurant::query()
            ->select('id')
            ->where('service_type', $serviceType)
            ->where('is_verified', true);
    }
    private function applyNearbyRestaurantFilter($query): void
    {
        if (! $this->hasCustomerLocation()) {
            return;
        }

        $latitude = (float) $this->customerLatitude;
        $longitude = (float) $this->customerLongitude;
        $radius = max(1.0, min(100.0, $this->deliveryRadius));
        $latitudeDelta = $radius / 111.0;
        $longitudeScale = max(0.1, cos(deg2rad($latitude)));
        $longitudeDelta = $radius / (111.0 * $longitudeScale);

        $query->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereBetween('latitude', [$latitude - $latitudeDelta, $latitude + $latitudeDelta])
            ->whereBetween('longitude', [$longitude - $longitudeDelta, $longitude + $longitudeDelta]);

        if ($query->getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        $haversine = '(6371 * acos(least(1, greatest(-1, cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) + sin(radians(?)) * sin(radians(latitude))))))';
        $bindings = [$latitude, $longitude, $latitude, $radius];

        $query->whereRaw("{$haversine} <= ?", $bindings)
            ->whereRaw("{$haversine} <= COALESCE(NULLIF(delivery_radius, 0), ?)", $bindings);
    }
    private function hasCustomerLocation(): bool
    {
        return $this->customerLatitude !== null && $this->customerLongitude !== null;
    }

    private function buildLocalEtaRange(?int $minutes): ?string
    {
        if ($minutes === null || $minutes <= 0) {
            return null;
        }

        $upper = $minutes <= 10 ? $minutes + 5 : $minutes + 7;

        return $minutes . '-' . $upper . ' mins';
    }

    private function deliveryFeeForRestaurant(Restaurant $restaurant): float
    {
        if (isset($restaurant->distance)) {
            return round((float) DeliveryChargeSetting::getDeliveryCharge((float) $restaurant->distance), 2);
        }

        return (float) ($restaurant->delivery_fee ?? DeliveryChargeSetting::getDeliveryCharge());
    }

    private function formatHomeMenuItem(MenuItem $item): array
    {
        $images = collect($item->images ?? [])
            ->map(fn ($image) => $this->resolveStoredOrAbsoluteImage(is_array($image) ? ($image['path'] ?? $image['url'] ?? $image['image'] ?? null) : $image))
            ->filter()
            ->values()
            ->all();
        $primaryImage = $this->resolveStoredOrAbsoluteImage($item->image);

        if ($primaryImage && ! in_array($primaryImage, $images, true)) {
            array_unshift($images, $primaryImage);
        }
        $storeOpen = (bool) $item->restaurant?->isOpenNow();
        $isOrderable = $item->is_scheduled_available && $storeOpen;
        $availabilityStatus = $isOrderable
            ? 'available'
            : (! $storeOpen
                ? 'restaurant_closed'
                : ($item->track_inventory && ! $item->hasInventoryAvailable() ? 'out_of_stock' : 'item_unavailable'));

        $price = (float) $item->price;
        $discountedPrice = $item->discounted_price !== null ? (float) $item->discounted_price : null;
        $hasDiscount = $discountedPrice !== null && $discountedPrice > 0 && $discountedPrice < $price;
        $effectivePrice = $hasDiscount ? $discountedPrice : $price;
        $originalPrice = $hasDiscount ? $price : null;
        $saveAmount = $hasDiscount ? round($price - $discountedPrice, 2) : 0.0;
        $discountPercentage = ($hasDiscount && $price > 0) ? (int) round((($price - $discountedPrice) / $price) * 100) : 0;

        return [
            'id' => $item->id,
            'menu_item_id' => $item->id,
            'master_menu_item_id' => $item->master_menu_item_id,
            'name' => $item->name,
            'sku' => $item->sku,
            'description' => $item->description,
            'image' => $primaryImage,
            'image_url' => $primaryImage,
            'images' => $images,
            'price' => $price,
            'discounted_price' => $discountedPrice,
            'effective_price' => $effectivePrice,
            'original_price' => $originalPrice,
            'save_amount' => $saveAmount,
            'discount_percentage' => $discountPercentage,
            'restaurant_id' => $item->restaurant_id,
            'restaurant_name' => $item->restaurant?->name ?? ($this->serviceType === 'grocery' ? 'Store' : 'Store'),
            'brand_id' => $item->brand_id,
            'brand_name' => $item->brand?->name,
            'brand_image' => $item->brand?->image_url,
            'category_id' => $item->category_id,
            'category_name' => $item->category?->name,
            'global_category_id' => $item->category?->global_category_id ?? $item->masterMenuItem?->global_category_id,
            'global_subcategory_id' => $item->category?->global_subcategory_id ?? $item->masterMenuItem?->global_subcategory_id,
            'global_category_name' => $item->masterMenuItem?->category_name,
            'subcategory_name' => $item->masterMenuItem?->subcategory_name,
            'is_veg' => (bool) $item->is_veg,
            'food_type' => $item->food_type,
            'rating' => $item->rating !== null ? (float) $item->rating : null,
            'total_orders' => (int) ($item->total_orders ?? 0),
            'is_available' => $isOrderable,
            'restaurant_is_open_now' => $storeOpen,
            'is_orderable_now' => $isOrderable,
            'availability_status' => $availabilityStatus,
            'track_inventory' => (bool) $item->track_inventory,
            'stock_quantity' => $item->stock_quantity,
            'in_stock' => $item->hasInventoryAvailable(),
            'replacement_available' => (bool) $item->replacement_available,
            'replacement_policy' => $item->replacement_available ? $item->replacement_policy : null,
            'custom_fields' => $item->custom_fields ?? [],
            'color_variants' => collect($item->color_variants ?? [])->map(function ($variant) {
                if (! is_array($variant)) {
                    return null;
                }

                return [
                    'name' => $variant['name'] ?? '',
                    'hex' => $variant['hex'] ?? null,
                    'image' => isset($variant['image']) ? $this->resolveStoredOrAbsoluteImage($variant['image']) : null,
                    'image_url' => isset($variant['image']) ? $this->resolveStoredOrAbsoluteImage($variant['image']) : null,
                    'price_mode' => $variant['price_mode'] ?? 'same',
                    'price' => isset($variant['price']) ? (float) $variant['price'] : null,
                    'is_available' => (bool) ($variant['is_available'] ?? true),
                ];
            })->filter()->values()->all(),
            'preparation_time' => $item->preparation_time,
            'tags' => $item->tags ?? [],
            'is_recommended' => (bool) $item->is_recommended,
            'is_bestseller' => (bool) $item->is_bestseller,
            'is_new' => (bool) $item->is_new,
            'variants' => $item->variants ?? [],
            'add_ons' => $item->add_ons ?? [],
        ];
    }

    private function formatHomeMasterMenuItem(MasterMenuItem $item, ?MenuItem $menuItem = null): array
    {
        $image = $this->resolveStoredOrAbsoluteImage($menuItem?->image ?: $item->image);

        return [
            'id' => $menuItem?->id ?? $item->id,
            'menu_item_id' => $menuItem?->id,
            'master_menu_item_id' => $item->id,
            'name' => $menuItem?->name ?? $item->name,
            'description' => $menuItem?->description ?? $item->description,
            'image' => $image,
            'image_url' => $image,
            'images' => $image ? [$image] : [],
            'price' => (float) ($menuItem?->price ?? 0),
            'discounted_price' => $menuItem?->discounted_price !== null ? (float) $menuItem->discounted_price : null,
            'restaurant_id' => (int) ($menuItem?->restaurant_id ?? 0),
            'restaurant_name' => $menuItem?->restaurant?->name ?? ($this->serviceType === 'grocery' ? 'Store' : 'Store'),
            'brand_id' => $menuItem?->brand_id ?? $item->brand_id,
            'brand_name' => $menuItem?->brand?->name ?? $item->brand?->name,
            'brand_image' => $menuItem?->brand?->image_url ?? $item->brand?->image_url,
            'category_name' => $menuItem?->category?->name ?? $item->category_name,
            'global_category_id' => $menuItem?->category?->global_category_id ?? $item->global_category_id,
            'global_subcategory_id' => $menuItem?->category?->global_subcategory_id ?? $item->global_subcategory_id,
            'global_category_name' => $item->category_name,
            'subcategory_name' => $item->subcategory_name,
            'is_veg' => $menuItem !== null ? (bool) $menuItem->is_veg : $item->food_type === 'veg',
            'food_type' => $menuItem?->food_type ?? $item->food_type,
            'rating' => $menuItem?->rating !== null ? (float) $menuItem->rating : null,
            'is_available' => $menuItem !== null ? (bool) $menuItem->is_available : false,
            'restaurant_is_open_now' => $menuItem?->restaurant?->isOpenNow() ?? false,
            'is_orderable_now' => $menuItem !== null ? (bool) $menuItem->is_scheduled_available : false,
            'availability_status' => $menuItem !== null ? 'available' : 'store_unavailable',
            'track_inventory' => $menuItem !== null ? (bool) $menuItem->track_inventory : false,
            'stock_quantity' => $menuItem?->stock_quantity,
            'in_stock' => $menuItem?->hasInventoryAvailable() ?? false,
            'replacement_available' => $menuItem !== null ? (bool) $menuItem->replacement_available : false,
            'custom_fields' => $menuItem?->custom_fields ?? [],
            'tags' => $menuItem?->tags ?? [],
            'is_recommended' => $menuItem !== null ? (bool) $menuItem->is_recommended : false,
            'is_bestseller' => $menuItem !== null ? (bool) $menuItem->is_bestseller : false,
            'is_new' => $menuItem !== null ? (bool) $menuItem->is_new : false,
            'variants' => $menuItem?->variants ?? [],
            'add_ons' => $menuItem?->add_ons ?? [],
        ];
    }

    private function resolveCuisineSection(HomeSection $section): ?array
    {
        $configuration = $section->configuration ?? [];
        $limit = max(1, min(24, (int) ($configuration['limit'] ?? 8)));
        $globalCategoryIds = collect($configuration['global_category_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->values();

        if ($globalCategoryIds->isNotEmpty() || $section->data_source === 'auto') {
            $globalQuery = GlobalMenuCategory::query()
                ->where('service_type', $this->serviceType)
                ->active()
                ->with('parent')
                ->orderBy('display_order')
                ->orderBy('name');

            if ($globalCategoryIds->isNotEmpty()) {
                $globalQuery->whereIn('id', $globalCategoryIds->all());
            } else {
                $globalQuery->parents();
            }

            $items = $globalQuery->limit($limit)->get(['id', 'parent_id', 'name', 'slug', 'description', 'image']);

            if ($globalCategoryIds->isNotEmpty()) {
                $ordered = $items->keyBy('id');
                $items = $globalCategoryIds->map(fn (int $id) => $ordered->get($id))->filter()->values();
            }

            if ($items->isNotEmpty()) {
                $items = $this->attachCuisineImagesToGlobalCategories($items);
            }

            if ($items->isNotEmpty() || $globalCategoryIds->isNotEmpty()) {
                return [
                    'token' => 'home_section:'.$section->id,
                    'type' => 'cuisine_grid',
                    'title' => $section->title,
                    'subtitle' => $section->subtitle,
                    'enabled' => $items->isNotEmpty(),
                    'items' => $items,
                    'style' => $this->sectionStyle($section),
                ];
            }
        }

        $query = Cuisine::query()
            ->where('is_active', true)
            ->orderByDesc('popular')
            ->orderBy('display_order')
            ->orderBy('name');

        if ($section->data_source === 'manual') {
            $cuisineIds = collect($configuration['cuisine_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->values();
            if ($cuisineIds->isEmpty()) {
                return null;
            }

            $query->whereIn('id', $cuisineIds->all());
        } elseif ((bool) ($configuration['popular_only'] ?? false)) {
            $query->where('popular', true);
        }

        $items = $query->limit($limit)->get(['id', 'name', 'icon', 'image']);

        if ($section->data_source === 'manual') {
            $ordered = $items->keyBy('id');
            $items = $cuisineIds->map(fn (int $id) => $ordered->get($id))->filter()->values();
        }

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'cuisine_grid',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => $items->isNotEmpty(),
            'items' => $items,
            'style' => $this->sectionStyle($section),
        ];
    }

    private function resolveBrandSection(HomeSection $section): ?array
    {
        $configuration = $section->configuration ?? [];
        $limit = max(1, min(18, (int) ($configuration['limit'] ?? 8)));
        $selectedScope = $configuration['restaurant_scope'] ?? 'featured';

        if ($this->serviceType !== 'food') {
            if ($this->deliveryZoneOnly && ! $this->hasCustomerLocation()) {
                return [
                    'token' => 'home_section:'.$section->id,
                    'type' => 'shop_by_brand',
                    'title' => $section->title,
                    'subtitle' => $section->subtitle,
                    'enabled' => false,
                    'items' => [],
                    'style' => $this->sectionStyle($section),
                ];
            }

            $query = Brand::query()
                ->where('service_type', $this->serviceType)
                ->where('is_active', true)
                ->whereHas('menuItems', function ($itemQuery) {
                    $itemQuery
                        ->where('is_available', true)
                        ->where(function ($query) {
                            $query->where('track_inventory', false)
                                ->orWhereNull('track_inventory')
                                ->orWhere('stock_quantity', '>', 0);
                        })
                        ->where(function ($query) {
                            $query->whereNull('approval_status')
                                ->orWhere('approval_status', 'approved');
                        })
                        ->whereHas('restaurant', function ($restaurantQuery) {
                            $restaurantQuery
                                ->where('service_type', $this->serviceType)
                                ->where('is_verified', true);

                            if ($this->hasCustomerLocation()) {
                                $this->applyNearbyRestaurantFilter($restaurantQuery);
                            }
                        });
                })
                ->orderBy('display_order')
                ->orderBy('name');

            if ($section->data_source === 'manual') {
                $brandIds = collect($configuration['brand_ids'] ?? [])
                    ->map(fn ($id) => (int) $id)
                    ->filter()
                    ->values();

                if ($brandIds->isEmpty()) {
                    return null;
                }

                $query->whereIn('id', $brandIds->all());
            }

            $brands = $query->limit($limit)->get();

            if ($section->data_source === 'manual') {
                $orderedBrands = $brands->keyBy('id');
                $brands = $brandIds
                    ->map(fn (int $id) => $orderedBrands->get($id))
                    ->filter()
                    ->values();
            }

            $items = $brands->map(function (Brand $brand) use ($configuration) {
                $thumbnailPath = $configuration['brand_thumbnails'][(string) $brand->id]
                    ?? $configuration['brand_thumbnails'][$brand->id]
                    ?? null;
                $thumbnail = $this->resolveStoredOrAbsoluteImage($thumbnailPath) ?: $brand->image_url;

                return [
                    'id' => $brand->id,
                    'brand_id' => $brand->id,
                    'name' => $brand->name,
                    'image' => $brand->image_url,
                    'image_url' => $brand->image_url,
                    'logo' => $brand->image_url,
                    'thumbnail_image_url' => $thumbnail,
                    'thumbnail_media_type' => str_ends_with(strtolower(parse_url((string) $thumbnail, PHP_URL_PATH) ?? ''), '.gif') ? 'gif' : 'image',
                    'service_type' => $this->serviceType,
                ];
            })->values();

            return [
                'token' => 'home_section:'.$section->id,
                'type' => 'shop_by_brand',
                'title' => $section->title,
                'subtitle' => $section->subtitle,
                'enabled' => $items->isNotEmpty(),
                'items' => $items,
                'style' => $this->sectionStyle($section),
            ];
        }

        if ($this->deliveryZoneOnly && ! $this->hasCustomerLocation()) {
            return [
                'token' => 'home_section:'.$section->id,
                'type' => 'shop_by_brand',
                'title' => $section->title,
                'subtitle' => $section->subtitle,
                'enabled' => true,
                'items' => [],
                'style' => $this->sectionStyle($section),
            ];
        }

        $query = Restaurant::query()
            ->where('service_type', $this->serviceType)
            ->where('is_verified', true)
            ->where(function ($builder) {
                $builder
                    ->whereNotNull('logo_image')
                    ->where('logo_image', '!=', '');
            });

        if ($section->data_source === 'manual') {
            $restaurantIds = collect($configuration['restaurant_ids'] ?? [])
                ->map(fn ($id) => (int) $id)
                ->filter()
                ->values();

            if ($restaurantIds->isEmpty()) {
                return null;
            }

            $query->whereIn('id', $restaurantIds->all());
        } else {
            match ($selectedScope) {
                'top_rated' => $query->orderByDesc('rating')->orderByDesc('total_ratings'),
                'latest' => $query->latest(),
                'most_ordered' => $query->withCount('orders')->orderByDesc('orders_count')->orderByDesc('rating'),
                'pure_veg' => $query->where('is_pure_veg', true)->orderByDesc('rating'),
                'open_now' => $query->where('is_open', true)->orderByDesc('rating'),
                default => $query
                    ->where('is_featured', true)
                    ->where(function ($builder) {
                        $builder->whereNull('ad_expiry')->orWhere('ad_expiry', '>=', now());
                    })
                    ->orderByDesc('rating'),
            };
        }

        if ($this->hasCustomerLocation()) {
            $query->nearby(
                $this->customerLatitude,
                $this->customerLongitude,
                $this->deliveryRadius
            );
        }

        $restaurants = $query->limit($limit)->get();

        if (
            $section->data_source !== 'manual' &&
            $restaurants->isEmpty() &&
            $selectedScope === 'featured'
        ) {
            $restaurants = Restaurant::query()
                ->where('service_type', $this->serviceType)
                ->where('is_verified', true)
                ->where(function ($builder) {
                    $builder
                        ->whereNotNull('logo_image')
                        ->where('logo_image', '!=', '');
                })
                ->when($this->hasCustomerLocation(), function ($query) {
                    $query->nearby(
                        $this->customerLatitude,
                        $this->customerLongitude,
                        $this->deliveryRadius
                    );
                })
                ->orderByDesc('rating')
                ->orderByDesc('total_ratings')
                ->orderBy('name')
                ->limit($limit)
                ->get();
        }

        if ($section->data_source === 'manual') {
            $orderedRestaurants = $restaurants->keyBy('id');
            $restaurants = $restaurantIds
                ->map(fn (int $id) => $orderedRestaurants->get($id))
                ->filter()
                ->values();
        }

        $items = $restaurants
            ->map(fn (Restaurant $restaurant) => [
                'id' => $restaurant->id,
                'name' => $restaurant->name,
                'logo' => MediaStorage::url($restaurant->logo_image),
                'logo_image' => MediaStorage::url($restaurant->logo_image),
                'image' => MediaStorage::url($restaurant->logo_image),
                'restaurant_id' => $restaurant->id,
            ])
            ->values();

        return [
            'token' => 'home_section:'.$section->id,
            'type' => 'shop_by_brand',
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'enabled' => true,
            'items' => $items,
            'style' => $this->sectionStyle($section),
        ];
    }

    private function resolveStoredOrAbsoluteImage(?string $image): ?string
    {
        if (! $image) {
            return null;
        }

        return str_starts_with($image, 'http://') || str_starts_with($image, 'https://')
            ? $image
            : MediaStorage::url($image);
    }

    private function heroMediaType(string $mediaUrl): string
    {
        $normalized = strtolower(parse_url($mediaUrl, PHP_URL_PATH) ?? $mediaUrl);

        if (str_ends_with($normalized, '.json')) {
            return 'lottie';
        }

        return 'image';
    }

    private function attachCuisineImagesToGlobalCategories(Collection $categories): Collection
    {
        $imagesByKey = [];

        Cuisine::query()
            ->where('is_active', true)
            ->whereNotNull('image')
            ->get(['name', 'slug', 'image'])
            ->each(function (Cuisine $cuisine) use (&$imagesByKey): void {
                foreach ([$cuisine->slug, $cuisine->name] as $key) {
                    $normalized = Str::slug((string) $key);
                    if ($normalized !== '' && ! isset($imagesByKey[$normalized])) {
                        $imagesByKey[$normalized] = $cuisine->image;
                    }
                }
            });

        return $categories->map(function (GlobalMenuCategory $category) use ($imagesByKey): GlobalMenuCategory {
            $image = $imagesByKey[Str::slug((string) $category->slug)]
                ?? $imagesByKey[Str::slug((string) $category->name)]
                ?? null;

            if (! $category->image && $image) {
                $category->setAttribute('image', $image);
            }

            if ($category->image) {
                $category->setAttribute('image_url', $this->resolveStoredOrAbsoluteImage($category->image));
            }

            return $category;
        });
    }

    public function builtInSectionStyle(string $token): array
    {
        if (! array_key_exists($token, $this->builtInDefinitions())) {
            return [
                'background_color' => '#FFFFFF',
                'background_opacity' => 0.88,
                'background_image' => null,
                'background_image_path' => null,
                'promo_card_block_style' => 'block',
                'promo_card_text_visibility' => 'show',
                'selected_subcategory_ids' => [],
                'subcategory_media' => [],
            ];
        }

        $stored = json_decode((string) AppSetting::getValue($this->builtInStyleKey($token), '{}'), true);
        $stored = is_array($stored) ? $stored : [];
        $backgroundImage = $stored['background_image'] ?? null;

        return array_merge($stored, [
            'background_color' => $stored['background_color'] ?? '#FFFFFF',
            'background_opacity' => max(0, min(1, (float) ($stored['background_opacity'] ?? 0.88))),
            'background_image' => is_string($backgroundImage) && $backgroundImage !== ''
                ? MediaStorage::url($backgroundImage)
                : null,
            'background_image_path' => is_string($backgroundImage) && $backgroundImage !== '' ? $backgroundImage : null,
            'promo_card_block_style' => in_array((string) ($stored['promo_card_block_style'] ?? 'block'), ['block', 'transparent'], true) ? (string) ($stored['promo_card_block_style'] ?? 'block') : 'block',
            'promo_card_text_visibility' => in_array((string) ($stored['promo_card_text_visibility'] ?? 'show'), ['show', 'hide'], true) ? (string) ($stored['promo_card_text_visibility'] ?? 'show') : 'show',
            'selected_subcategory_ids' => collect($stored['selected_subcategory_ids'] ?? [])->map(fn ($id) => (int) $id)->values()->all(),
            'subcategory_media' => $this->resolvedSubcategoryMediaOverrides($stored['subcategory_media'] ?? []),
        ]);
    }

    private function resolvedSubcategoryMediaOverrides(mixed $media): array
    {
        if (! is_array($media)) {
            return [];
        }

        $resolved = [];
        foreach ($media as $id => $row) {
            if (! is_array($row)) {
                continue;
            }

            $image = $row['image'] ?? null;
            $cardBackgroundImage = $row['card_background_image'] ?? null;
            $resolved[(string) $id] = array_merge($row, [
                'image_url' => is_string($image) && $image !== '' ? $this->resolveStoredOrAbsoluteImage($image) : null,
                'card_background_image_url' => is_string($cardBackgroundImage) && $cardBackgroundImage !== ''
                    ? $this->resolveStoredOrAbsoluteImage($cardBackgroundImage)
                    : null,
            ]);
        }

        return $resolved;
    }

    private function sectionStyle(HomeSection $section): array
    {
        $configuration = $section->configuration ?? [];
        $backgroundImage = $configuration['background_image'] ?? null;

        return [
            'background_color' => $configuration['background_color'] ?? '#FFFFFF',
            'background_opacity' => max(0, min(1, (float) ($configuration['background_opacity'] ?? 0.88))),
            'background_image' => is_string($backgroundImage) && $backgroundImage !== ''
                ? MediaStorage::url($backgroundImage)
                : null,
            'layout_variant' => $configuration['layout_variant'] ?? null,
            'promo_card_block_style' => in_array((string) ($configuration['promo_card_block_style'] ?? 'block'), ['block', 'transparent'], true) ? (string) ($configuration['promo_card_block_style'] ?? 'block') : 'block',
            'promo_card_text_visibility' => in_array((string) ($configuration['promo_card_text_visibility'] ?? 'show'), ['show', 'hide'], true) ? (string) ($configuration['promo_card_text_visibility'] ?? 'show') : 'show',
        ];
    }

    private function hiddenBuiltInTokens(): array
    {
        $stored = json_decode((string) AppSetting::getValue($this->hiddenBuiltInSettingKey(), '[]'), true);
        if (! is_array($stored)) {
            return [];
        }

        $knownTokens = array_keys($this->builtInDefinitions());

        return array_values(array_filter(
            array_map('strval', $stored),
            static fn (string $token) => in_array($token, $knownTokens, true)
        ));
    }

    private function builtInTitle(string $token, array $definition): string
    {
        $stored = trim((string) AppSetting::getValue($this->builtInTitleKey($token), ''));

        if ($stored !== '') {
            return $stored;
        }

        $legacyKey = match ($token) {
            'categories' => 'category_section_title',
            'restaurant_discovery' => 'restaurants_section_title',
            default => null,
        };

        if ($legacyKey !== null) {
            $legacy = trim((string) AppSetting::getValue($legacyKey, ''));
            if ($legacy !== '') {
                return $legacy;
            }
        }

        return $definition['title'];
    }

    private function builtInSubtitle(string $token, array $definition): string
    {
        $stored = trim((string) AppSetting::getValue($this->builtInSubtitleKey($token), ''));

        if ($stored !== '') {
            return $stored;
        }

        $legacyKey = match ($token) {
            'categories' => 'category_section_subtitle',
            'restaurant_discovery' => 'restaurants_section_subtitle',
            default => null,
        };

        if ($legacyKey !== null) {
            $legacy = trim((string) AppSetting::getValue($legacyKey, ''));
            if ($legacy !== '') {
                return $legacy;
            }
        }

        return $definition['subtitle'];
    }

    private function hiddenBuiltInSettingKey(): string
    {
        return $this->serviceType === 'food'
            ? 'homepage_hidden_built_in_sections'
            : $this->serviceType.'_homepage_hidden_built_in_sections';
    }

    private function builtInTitleKey(string $token): string
    {
        return $this->serviceType.'_homepage_built_in_'.$token.'_title';
    }

    private function builtInSubtitleKey(string $token): string
    {
        return $this->serviceType.'_homepage_built_in_'.$token.'_subtitle';
    }

    private function builtInStyleKey(string $token): string
    {
        return $this->serviceType.'_homepage_built_in_'.$token.'_style';
    }
    private function sectionOrderSettingKey(): string
    {
        return $this->serviceType === 'food'
            ? 'homepage_section_order'
            : $this->serviceType.'_homepage_section_order';
    }

    private function normalizeServiceType(string $serviceType): string
    {
        $serviceType = trim($serviceType) ?: 'food';

        return Service::query()->where('slug', $serviceType)->exists()
            ? $serviceType
            : 'food';
    }

    /** @var array<string, string> Label per service, so building a home doesn't re-query it for every section. */
    private array $serviceLabels = [];

    private function serviceLabel(): string
    {
        return $this->serviceLabels[$this->serviceType] ??= $this->resolveServiceLabel();
    }

    private function resolveServiceLabel(): string
    {
        $service = Service::query()->where('slug', $this->serviceType)->first(['name', 'header_label']);

        return trim((string) ($service?->header_label ?: $service?->name ?: Str::headline($this->serviceType)));
    }
}







