<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HomeSectionStoreRequest;
use App\Http\Requests\Admin\HomeSectionUpdateRequest;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Cuisine;
use App\Models\GlobalMenuCategory;
use App\Models\HomeSection;
use App\Models\HomePromo;
use App\Models\MasterMenuItem;
use App\Models\Promotion;
use App\Models\Restaurant;
use App\Models\Service;
use App\Services\HomeSectionService;
use App\Services\MediaStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class HomeSectionController extends Controller
{
    public function __construct(private readonly HomeSectionService $homeSectionService)
    {
    }

    public function index(): View
    {
        $serviceType = $this->resolveServiceType(request()->string('service_type', 'grocery')->toString());
        $sections = $this->homeSectionService->adminSections($serviceType);
        $previewSections = $this->homeSectionService->publicSections(
            serviceType: $serviceType,
            displayPlatform: 'app',
        );

        return view('admin.home-sections.index', [
            'sections' => $sections,
            'summary' => [
                'total' => $sections->count(),
                'dynamic' => $sections->where('source', 'dynamic')->count(),
                'built_in' => $sections->where('source', 'built_in')->count(),
                'active' => $sections->where('is_active', true)->count(),
            ],
            'serviceType' => $serviceType,
            'services' => $this->serviceOptions(),
            'previewSections' => $previewSections,
            'previewBanners' => $this->previewBanners($serviceType),
        ]);
    }
    public function create(): View
    {
        $serviceType = $this->resolveServiceType(request()->string('service_type', 'grocery')->toString());
        $sectionType = request()->string('section_type', 'restaurant_grid')->toString();
        $sectionType = array_key_exists($sectionType, HomeSection::TYPES) ? $sectionType : 'restaurant_grid';
        $dataSource = request()->string('data_source', 'auto')->toString();
        $dataSource = array_key_exists($dataSource, HomeSection::SOURCES) ? $dataSource : 'auto';
        $layoutVariant = request()->string('layout_variant', 'grid')->toString();
        $layoutVariant = in_array($layoutVariant, ['grid', 'category_grid', 'subcategory_chips', 'product_rail', 'store_rail', 'banner', 'hero', 'combo_offer', 'scroller'], true)
            ? $layoutVariant
            : 'grid';

        return view('admin.home-sections.create', $this->formData(new HomeSection([
            'service_type' => $serviceType,
            'section_type' => $sectionType,
            'data_source' => $dataSource,
            'display_order' => 0,
            'is_active' => true,
            'configuration' => [
                'limit' => 8,
                'content_target' => 'auto',
                'layout_variant' => $layoutVariant,
                'restaurant_scope' => 'featured',
                'restaurant_ids' => [],
                'banner_ids' => [],
                'cuisine_ids' => [],
                'global_category_ids' => [],
                'category_home_ids' => [],
                'menu_item_ids' => [],
                'brand_ids' => [],
                'brand_thumbnails' => [],
                'promotion_ids' => [],
                'home_promo_ids' => [],
                'cards' => [],
                'popular_only' => false,
                'min_spend' => 499,
                'badge_text' => 'LOWER PRICES',
                'condition_text' => null,
                'button_text' => 'Explore Now',
                'gradient_start' => '#8AE88B',
                'gradient_end' => '#16A34A',
                'ticker_bg_color' => '#D6F0E0',
                'category_id' => null,
                'deals' => [],
                'pass_title' => 'Hyperdash Saver Pass',
                'pass_tagline' => 'Save up to ₹1,200 every month on daily essentials',
                'pass_price' => '₹49 for 30 days',
                'staple_items' => [],
                'benefits' => [],
                'background_color' => '#FFFFFF',
                'background_opacity' => 0.88,
                'background_image' => null,
                'hero_media' => null,
            ],
        ])));
    }
    public function store(HomeSectionStoreRequest $request): RedirectResponse
    {
        HomeSection::query()->create($this->payload($request->validated()));

        return redirect()->route('admin.home-sections.index', ['service_type' => $request->validated('service_type')])
            ->with('success', 'Home section created successfully.');
    }

    public function edit(HomeSection $homeSection): View
    {
        return view('admin.home-sections.edit', $this->formData($homeSection));
    }

    public function update(HomeSectionUpdateRequest $request, HomeSection $homeSection): RedirectResponse
    {
        $homeSection->update($this->payload($request->validated(), $homeSection));

        return redirect()->route('admin.home-sections.index', ['service_type' => $request->validated('service_type')])
            ->with('success', 'Home section updated successfully.');
    }

    public function destroy(HomeSection $homeSection): RedirectResponse
    {
        $serviceType = $homeSection->service_type;
        $configuration = $homeSection->configuration ?? [];
        foreach (['background_image', 'hero_media'] as $key) {
            MediaStorage::delete($configuration[$key] ?? null);
        }
        foreach ($configuration['brand_thumbnails'] ?? [] as $thumbnail) {
            MediaStorage::delete($thumbnail);
        }
        foreach ($configuration['cards'] ?? [] as $card) {
            if (! empty($card['image'])) {
                MediaStorage::delete($card['image']);
            }
        }

        $homeSection->delete();

        return redirect()->route('admin.home-sections.index', ['service_type' => $serviceType])
            ->with('success', 'Home section deleted successfully.');
    }

    public function toggle(HomeSection $homeSection): RedirectResponse
    {
        $homeSection->update(['is_active' => ! $homeSection->is_active]);

        return redirect()->route('admin.home-sections.index', ['service_type' => $homeSection->service_type])
            ->with('success', $homeSection->is_active ? 'Home section shown on homepage.' : 'Home section hidden from homepage.');
    }
    public function reorder(): RedirectResponse
    {
        $payload = request()->validate([
            'ordered_tokens' => ['required', 'array'],
            'ordered_tokens.*' => ['required', 'string'],
            'service_type' => ['required', 'string', 'exists:services,slug'],
        ]);

        $this->homeSectionService->adminSections($payload['service_type']);
        $this->homeSectionService->reorder($payload['ordered_tokens']);

        return redirect()->route('admin.home-sections.index', ['service_type' => $payload['service_type']])
            ->with('success', 'Homepage section order updated successfully.');
    }


    public function editBuiltIn(string $token): View
    {
        $serviceType = $this->resolveServiceType(request()->string('service_type', 'grocery')->toString());
        $sections = $this->homeSectionService->adminSections($serviceType);
        $section = $sections->firstWhere('token', $token);

        abort_unless($section !== null && ($section['source'] ?? null) === 'built_in', 404);

        $style = $this->homeSectionService->builtInSectionStyle($token);
        $subcategories = GlobalMenuCategory::query()
            ->active()
            ->where('service_type', $serviceType)
            ->whereNotNull('parent_id')
            ->with('parent:id,name')
            ->orderBy('display_order')
            ->orderBy('name')
            ->get(['id', 'parent_id', 'name', 'image', 'card_background_image', 'card_background_color', 'card_text_color', 'display_order', 'is_active']);

        return view('admin.home-sections.built-in-edit', [
            'section' => $section,
            'token' => $token,
            'serviceType' => $serviceType,
            'services' => $this->serviceOptions(),
            'style' => $style,
            'subcategories' => $subcategories,
            'selectedSubcategoryIds' => collect($style['selected_subcategory_ids'] ?? [])->map(fn ($id) => (int) $id)->all(),
            'subcategoryMedia' => is_array($style['subcategory_media'] ?? null) ? $style['subcategory_media'] : [],
        ]);
    }
    public function toggleBuiltIn(string $token): RedirectResponse
    {
        $serviceType = $this->resolveServiceType(request()->string('service_type', 'grocery')->toString());
        $this->homeSectionService->adminSections($serviceType);
        $isHidden = $this->homeSectionService->toggleBuiltInVisibility($token);

        return redirect()->route('admin.home-sections.index', ['service_type' => $serviceType])
            ->with('success', $isHidden ? 'Built-in section hidden from homepage.' : 'Built-in section shown on homepage.');
    }

    public function updateBuiltIn(string $token): RedirectResponse
    {
        $serviceType = $this->resolveServiceType(request()->string('service_type', 'grocery')->toString());
        $payload = request()->validate([
            'title' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:500'],
            'background_color' => ['nullable', 'string', 'max:20'],
            'background_opacity' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'background_image' => ['nullable', 'image', 'max:4096'],
            'remove_background_image' => ['nullable', 'boolean'],
            'promo_card_block_style' => ['nullable', 'in:block,transparent'],
            'promo_card_text_visibility' => ['nullable', 'in:show,hide'],
            'selected_subcategory_ids' => ['nullable', 'array'],
            'selected_subcategory_ids.*' => ['integer'],
            'subcategory_media' => ['nullable', 'array'],
            'subcategory_media.*.card_background_color' => ['nullable', 'string', 'max:20'],
            'subcategory_media.*.card_text_color' => ['nullable', 'string', 'max:20'],
            'subcategory_media.*.image' => ['nullable', 'image', 'max:4096'],
            'subcategory_media.*.card_background_image' => ['nullable', 'image', 'max:4096'],
        ]);

        $this->homeSectionService->adminSections($serviceType);
        $currentStyle = $this->homeSectionService->builtInSectionStyle($token);
        $backgroundImagePath = $currentStyle['background_image_path'] ?? null;

        if (request()->boolean('remove_background_image')) {
            MediaStorage::delete($backgroundImagePath);
            $backgroundImagePath = null;
        }

        if (request()->hasFile('background_image')) {
            MediaStorage::delete($backgroundImagePath);
            $backgroundImagePath = request()->file('background_image')->store('home-sections/built-ins', 'public');
        }

        $subcategoryMedia = is_array($currentStyle['subcategory_media'] ?? null) ? $currentStyle['subcategory_media'] : [];
        foreach ((array) request()->input('subcategory_media', []) as $id => $row) {
            $key = (string) $id;
            $existing = is_array($subcategoryMedia[$key] ?? null) ? $subcategoryMedia[$key] : [];
            unset($existing['image_url'], $existing['card_background_image_url']);

            if (request()->boolean("subcategory_media.$key.remove_image")) {
                MediaStorage::delete($existing['image'] ?? null);
                $existing['image'] = null;
            }

            if (request()->boolean("subcategory_media.$key.remove_card_background_image")) {
                MediaStorage::delete($existing['card_background_image'] ?? null);
                $existing['card_background_image'] = null;
            }

            if (request()->hasFile("subcategory_media.$key.image")) {
                MediaStorage::delete($existing['image'] ?? null);
                $existing['image'] = request()->file("subcategory_media.$key.image")->store('home-sections/built-ins/subcategories', 'public');
            }

            if (request()->hasFile("subcategory_media.$key.card_background_image")) {
                MediaStorage::delete($existing['card_background_image'] ?? null);
                $existing['card_background_image'] = request()->file("subcategory_media.$key.card_background_image")->store('home-sections/built-ins/subcategories/backgrounds', 'public');
            }

            $existing['card_background_color'] = $row['card_background_color'] ?? ($existing['card_background_color'] ?? null);
            $existing['card_text_color'] = $row['card_text_color'] ?? ($existing['card_text_color'] ?? null);
            $subcategoryMedia[$key] = array_filter($existing, fn ($value) => $value !== null && $value !== '');
        }

        $style = [
            'background_color' => $payload['background_color'] ?? '#FFFFFF',
            'background_opacity' => (float) ($payload['background_opacity'] ?? 0.88),
            'background_image' => $backgroundImagePath,
            'promo_card_block_style' => $payload['promo_card_block_style'] ?? 'block',
            'promo_card_text_visibility' => $payload['promo_card_text_visibility'] ?? 'show',
            'selected_subcategory_ids' => collect($payload['selected_subcategory_ids'] ?? [])->map(fn ($id) => (int) $id)->values()->all(),
            'subcategory_media' => $subcategoryMedia,
        ];

        $this->homeSectionService->updateBuiltInContent(
            $token,
            $payload['title'],
            $payload['subtitle'] ?? null,
            $style,
        );

        return redirect()->route('admin.home-sections.built-in.edit', ['token' => $token, 'service_type' => $serviceType])
            ->with('success', 'Built-in section updated successfully.');
    }
    private function payload(array $validated, ?HomeSection $homeSection = null): array
    {
        $configuration = $homeSection?->configuration ?? [];
        $backgroundImagePath = $configuration['background_image'] ?? null;
        $removeBackgroundImage = (bool) ($validated['remove_background_image'] ?? false);

        if ($removeBackgroundImage && is_string($backgroundImagePath) && $backgroundImagePath !== '') {
            MediaStorage::delete($backgroundImagePath);
            $backgroundImagePath = null;
        }

        if (request()->hasFile('background_image')) {
            MediaStorage::delete($backgroundImagePath);

            $backgroundImagePath = request()->file('background_image')->store('home-sections', 'public');
        }

        $heroMediaPath = $this->uploadHeroSectionMedia(
            $configuration['hero_media'] ?? null,
            (bool) ($validated['remove_hero_media'] ?? false),
        );
        $brandThumbnailPaths = $this->processBrandThumbnails(
            (array) ($validated['brand_ids'] ?? []),
            (array) ($configuration['brand_thumbnails'] ?? []),
        );

        $processedCards = $this->processCardsPayload(
            (array) ($validated['cards'] ?? request()->input('cards', [])),
            (array) ($configuration['cards'] ?? [])
        );

        $processedDeals = $this->processDealsPayload(
            (array) ($validated['deals'] ?? request()->input('deals', []))
        );

        $processedStapleItems = $this->processStapleItemsPayload(
            (array) ($validated['staple_items'] ?? request()->input('staple_items', [])),
            (array) ($configuration['staple_items'] ?? [])
        );

        $processedBenefits = $this->processBenefitsPayload(
            (array) ($validated['benefits'] ?? request()->input('benefits', []))
        );

        return [
            'title' => $validated['title'],
            'subtitle' => $validated['subtitle'] ?? null,
            'service_type' => $validated['service_type'],
            'section_type' => $validated['section_type'],
            'data_source' => $validated['data_source'],
            'display_order' => (int) ($validated['display_order'] ?? 0),
            'is_active' => (bool) ($validated['is_active'] ?? false),
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'configuration' => [
                'limit' => (int) ($validated['limit'] ?? 8),
                'content_target' => $validated['content_target'] ?? 'auto',
                'restaurant_scope' => $validated['restaurant_scope'] ?? 'featured',
                'popular_only' => (bool) ($validated['popular_only'] ?? false),
                'banner_ids' => array_values(array_map('intval', $validated['banner_ids'] ?? [])),
                'restaurant_ids' => array_values(array_map('intval', $validated['restaurant_ids'] ?? [])),
                'cuisine_ids' => array_values(array_map('intval', $validated['cuisine_ids'] ?? [])),
                'global_category_ids' => array_values(array_map('intval', $validated['global_category_ids'] ?? [])),
                'category_home_ids' => array_values(array_unique(array_map('intval', $validated['category_home_ids'] ?? []))),
                'menu_item_ids' => array_values(array_map('intval', $validated['menu_item_ids'] ?? [])),
                'brand_ids' => array_values(array_map('intval', $validated['brand_ids'] ?? [])),
                'brand_thumbnails' => $brandThumbnailPaths,
                'promotion_ids' => array_values(array_map('intval', $validated['promotion_ids'] ?? [])),
                'home_promo_ids' => array_values(array_map('intval', $validated['home_promo_ids'] ?? [])),
                'cards' => $processedCards,
                'min_spend' => isset($validated['min_spend']) && $validated['min_spend'] !== '' ? (int) $validated['min_spend'] : 499,
                'badge_text' => $validated['badge_text'] ?? 'LOWER PRICES',
                'condition_text' => $validated['condition_text'] ?? null,
                'button_text' => $validated['button_text'] ?? 'Explore Now',
                'gradient_start' => $validated['gradient_start'] ?? '#8AE88B',
                'gradient_end' => $validated['gradient_end'] ?? '#16A34A',
                'ticker_bg_color' => $validated['ticker_bg_color'] ?? '#D6F0E0',
                'category_id' => isset($validated['category_id']) && $validated['category_id'] !== '' ? (int) $validated['category_id'] : null,
                'deals' => $processedDeals,
                'product_ids' => array_values(array_filter(array_map('intval', (array) ($validated['product_ids'] ?? request()->input('product_ids', []))))),
                'deal_prices' => $this->numericMap(request()->input('deal_prices', [])),
                'pass_title' => $validated['pass_title'] ?? 'Saver Pass',
                'pass_tagline' => $validated['pass_tagline'] ?? null,
                'pass_price' => $validated['pass_price'] ?? null,
                'price_amount' => isset($validated['price_amount']) && $validated['price_amount'] !== '' ? (float) $validated['price_amount'] : null,
                'duration_days' => isset($validated['duration_days']) && $validated['duration_days'] !== '' ? (int) $validated['duration_days'] : 30,
                'pass_discount_percent' => isset($validated['pass_discount_percent']) && $validated['pass_discount_percent'] !== '' ? (float) $validated['pass_discount_percent'] : 8,
                'item_pass_prices' => $this->numericMap(request()->input('item_pass_prices', [])),
                'staple_items' => $processedStapleItems,
                'benefits' => $processedBenefits,
                'background_color' => $validated['background_color'] ?? '#FFFFFF',
                'background_opacity' => (float) ($validated['background_opacity'] ?? 0.88),
                'background_image' => $backgroundImagePath,
                'hero_media' => $heroMediaPath,
            ],
        ];
    }

    private function processCardsPayload(array $rawCards, array $existingCards): array
    {
        $processed = [];
        foreach ($rawCards as $index => $card) {
            if (! is_array($card)) {
                continue;
            }
            $existingImage = $existingCards[$index]['image'] ?? ($card['existing_image'] ?? null);
            $imagePath = $existingImage;

            if (request()->boolean("cards.$index.remove_image")) {
                if (is_string($imagePath) && $imagePath !== '') {
                    MediaStorage::delete($imagePath);
                }
                $imagePath = null;
            }

            if (request()->hasFile("cards.$index.image")) {
                if (is_string($imagePath) && $imagePath !== '') {
                    MediaStorage::delete($imagePath);
                }
                $imagePath = request()->file("cards.$index.image")->store('home-sections/cards', 'public');
            }

            $processed[] = [
                'title' => $card['title'] ?? null,
                'price_range_label' => $card['price_range_label'] ?? null,
                'headline' => $card['headline'] ?? null,
                'subtitle' => $card['subtitle'] ?? null,
                'min_price' => isset($card['min_price']) && $card['min_price'] !== '' ? (float) $card['min_price'] : null,
                'max_price' => isset($card['max_price']) && $card['max_price'] !== '' ? (float) $card['max_price'] : null,
                'min_discount' => isset($card['min_discount']) && $card['min_discount'] !== '' ? (float) $card['min_discount'] : null,
                'bg_color' => $card['bg_color'] ?? null,
                'promo_id' => ! empty($card['promo_id']) ? (string) $card['promo_id'] : null,
                'home_promo_id' => isset($card['home_promo_id']) && $card['home_promo_id'] !== '' ? (int) $card['home_promo_id'] : null,
                'category_id' => isset($card['category_id']) && $card['category_id'] !== '' ? (int) $card['category_id'] : null,
                'image' => $imagePath,
            ];
        }

        return $processed;
    }

    /**
     * Normalise a `{master_menu_item_id: price}` map from the form, dropping
     * blanks and coercing to positive floats.
     */
    private function numericMap($raw): array
    {
        $out = [];
        foreach ((array) $raw as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $id = (int) $key;
            $amount = (float) $value;
            if ($id > 0 && $amount > 0) {
                $out[$id] = round($amount, 2);
            }
        }

        return $out;
    }

    private function processDealsPayload(array $rawDeals): array
    {
        $processed = [];
        foreach ($rawDeals as $deal) {
            if (! is_array($deal)) {
                continue;
            }
            $mrp = isset($deal['mrp']) && $deal['mrp'] !== '' ? (float) $deal['mrp'] : null;
            $dealPrice = isset($deal['deal_price']) && $deal['deal_price'] !== ''
                ? (float) $deal['deal_price']
                : (isset($deal['deal']) && $deal['deal'] !== '' ? (float) $deal['deal'] : null);

            if ($mrp !== null || $dealPrice !== null || ! empty($deal['name'])) {
                $processed[] = [
                    'mrp' => $mrp,
                    'deal' => $dealPrice,
                    'deal_price' => $dealPrice,
                    'name' => $deal['name'] ?? null,
                ];
            }
        }

        return $processed;
    }

    private function processStapleItemsPayload(array $rawItems, array $existingItems): array
    {
        $processed = [];
        foreach ($rawItems as $index => $item) {
            if (! is_array($item)) {
                continue;
            }
            $existingImage = $existingItems[$index]['image'] ?? ($item['existing_image'] ?? null);
            $imagePath = $existingImage;

            if (request()->boolean("staple_items.$index.remove_image")) {
                if (is_string($imagePath) && $imagePath !== '') {
                    MediaStorage::delete($imagePath);
                }
                $imagePath = null;
            }

            if (request()->hasFile("staple_items.$index.image")) {
                if (is_string($imagePath) && $imagePath !== '') {
                    MediaStorage::delete($imagePath);
                }
                $imagePath = request()->file("staple_items.$index.image")->store('home-sections/staples', 'public');
            }

            $processed[] = [
                'name' => $item['name'] ?? '',
                'unit' => $item['unit'] ?? '',
                'current_price' => isset($item['current_price']) && $item['current_price'] !== '' ? (float) $item['current_price'] : 0.0,
                'pass_price' => isset($item['pass_price']) && $item['pass_price'] !== '' ? (float) $item['pass_price'] : 0.0,
                'image' => $imagePath,
            ];
        }

        return $processed;
    }

    private function processBenefitsPayload(array $rawBenefits): array
    {
        $processed = [];
        foreach ($rawBenefits as $b) {
            if (! is_array($b)) {
                continue;
            }
            if (! empty($b['title'])) {
                $processed[] = [
                    'icon' => $b['icon'] ?? 'bolt_rounded',
                    'title' => (string) $b['title'],
                    'subtitle' => (string) ($b['subtitle'] ?? ''),
                ];
            }
        }

        return $processed;
    }

    private function processBrandThumbnails(array $selectedBrandIds, array $existing): array
    {
        $selected = collect($selectedBrandIds)->map(fn ($id) => (string) (int) $id)->filter(fn ($id) => $id !== '0')->unique()->values();
        $paths = [];

        foreach ($existing as $brandId => $path) {
            if (! $selected->contains((string) $brandId) || request()->boolean("remove_brand_thumbnail.$brandId")) {
                MediaStorage::delete($path);
                continue;
            }
            $paths[(string) $brandId] = $path;
        }

        foreach ($selected as $brandId) {
            $upload = request()->file("brand_thumbnail_uploads.$brandId");
            if (! $upload) {
                continue;
            }
            MediaStorage::delete($paths[$brandId] ?? null);
            $paths[$brandId] = $upload->store('home-sections/brand-thumbnails', 'public');
        }

        return $paths;
    }

    private function uploadHeroSectionMedia(?string $currentPath, bool $removeCurrent): ?string
    {
        if ($removeCurrent && is_string($currentPath) && $currentPath !== '') {
            $this->deletePublicFileIfExists($currentPath);
            $currentPath = null;
        }

        if (! request()->hasFile('hero_media')) {
            return $currentPath;
        }

        if (is_string($currentPath) && $currentPath !== '') {
            $this->deletePublicFileIfExists($currentPath);
        }

        return request()->file('hero_media')->store('home-sections/heroes', 'public');
    }

    private function deletePublicFileIfExists(string $path): void
    {
        MediaStorage::delete($path);
    }

    private function formData(HomeSection $homeSection): array
    {
        $serviceType = $this->resolveServiceType((string) $homeSection->service_type);

        $types = HomeSection::TYPES;
        if ($serviceType !== 'food') {

            $types['restaurant_grid'] = 'Store Grid';
            $types['featured_restaurants'] = 'Featured Stores';
            $types['nearby_restaurants'] = 'Nearby Stores';
            $types['popular_restaurants'] = 'Popular Stores';
            $types['cuisine_grid'] = 'Category Grid';
            $types['popular_dishes'] = 'Product Shelf';
            $types['recommended_for_you'] = 'Recommended Products & Stores';
        }

        return [
            'homeSection' => $homeSection,
            'types' => $types,
            'sources' => HomeSection::SOURCES,
            'restaurantScopes' => HomeSection::RESTAURANT_SCOPES,
            'serviceType' => $serviceType,
            'services' => $this->serviceOptions(),
            'banners' => Banner::query()
                ->whereIn('display_platform', ['app', 'both'])
                ->where(function ($query) use ($serviceType) {
                    $query->whereNull('service_type')->orWhere('service_type', $serviceType);
                })->orderBy('display_order')->orderByDesc('id')->get(['id', 'title']),
            'restaurants' => Restaurant::query()->where('is_verified', true)->where('service_type', $serviceType)->orderBy('name')->get(['id', 'name']),
            'cuisines' => Cuisine::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'globalCategories' => GlobalMenuCategory::query()
                ->active()
                ->where('service_type', $serviceType)
                ->parents()
                ->with(['children' => fn ($query) => $query->active()])
                ->orderBy('display_order')
                ->orderBy('name')
                ->get(['id', 'parent_id', 'name', 'display_order', 'is_active']),
            'menuItems' => MasterMenuItem::query()
                ->where('service_type', $serviceType)
                ->orderBy('category_name')
                ->orderBy('subcategory_name')
                ->orderBy('name')
                ->get(['id', 'name', 'category_name', 'subcategory_name', 'is_active']),
            // Real catalogue products (restaurant-level) for the MaxxSaver /
            // Saver Pass builders - these catalogues are not always mastered.
            'catalogProducts' => \App\Models\MenuItem::query()
                ->whereHas('restaurant', fn ($q) => $q->where('service_type', $serviceType)->where('is_verified', true))
                ->where('is_available', true)
                ->with(['category:id,name'])
                ->orderBy('name')
                ->limit(600)
                ->get(['id', 'name', 'category_id', 'price', 'discounted_price'])
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'category' => $p->category?->name ?: 'Uncategorised',
                    'price' => (float) ($p->discounted_price ?: $p->price),
                ])
                ->values(),
            'brands' => Brand::query()
                ->where('service_type', $serviceType)
                ->orderBy('display_order')
                ->orderBy('name')
                ->get(['id', 'name', 'is_active']),
            'promotions' => Promotion::query()
                ->active()
                ->orderBy('title')
                ->get(['id', 'title', 'promotion_type']),
            'homePromos' => HomePromo::query()
                ->where('service_type', $serviceType)
                ->where('is_active', true)
                ->orderBy('display_order')
                ->orderBy('name')
                ->get(['id', 'name', 'service_type']),
        ];
    }
    private function previewBanners(string $serviceType)
    {
        return Banner::query()
            ->where('is_active', true)
            ->whereIn('display_platform', ['app', 'both'])
            ->where(function ($query) use ($serviceType) {
                $query->whereNull('service_type')->orWhere('service_type', $serviceType);
            })
            ->orderBy('display_order')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Banner $banner) => [
                'id' => $banner->id,
                'title' => $banner->title,
                'image' => MediaStorage::url($banner->image),
                'image_url' => MediaStorage::url($banner->image),
                'banner_placement' => $banner->banner_placement ?? null,
            ])
            ->values();
    }
    private function resolveServiceType(string $serviceType): string
    {
        $serviceType = trim($serviceType) ?: 'grocery';

        return Service::query()->where('slug', $serviceType)->exists()
            ? $serviceType
            : (Service::query()->where('slug', 'grocery')->exists() ? 'grocery' : 'food');
    }

    private function serviceOptions()
    {
        return Service::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'header_color', 'header_visible', 'is_active']);
    }
}
