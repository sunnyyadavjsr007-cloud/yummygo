<?php

namespace App\Services;

use App\Models\AttributeSet;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Cuisine;
use App\Models\GlobalMenuCategory;
use App\Models\MenuItem;
use App\Models\ProductAttribute;
use App\Models\Restaurant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The product form of both panels: what it asks for, what it validates and what it saves. The admin panel and a store's own
 * panel use the same one, so a product looks and behaves the same wherever it was made.
 */
class CatalogProductForm
{
    /** Everything the wizard needs to draw itself for this store's service. */
    public function wizardData(Restaurant $restaurant, string $serviceType): array
    {
        $isFood = $serviceType === 'food';

        return [
            'categories' => Category::query()->where('restaurant_id', $restaurant->id)->orderBy('display_order')->orderBy('name')->get(),
            'brands' => $isFood ? collect() : Brand::query()->where('service_type', $serviceType)->orderBy('is_active', 'desc')->orderBy('name')->get(),
            'cuisines' => $isFood ? Cuisine::query()->where('is_active', true)->orderBy('display_order')->orderBy('name')->get() : collect(),
            'globalCategories' => $this->globalCategoryOptions($serviceType),
            'attributeSets' => AttributeSet::query()->where('is_active', true)->where(fn ($q) => $q->whereNull('service_type')->orWhere('service_type', $serviceType))->orderBy('name')->get(),
            'attributes' => ProductAttribute::query()->where('is_active', true)->forService($serviceType)->orderBy('sort_order')->orderBy('name')->get(),
        ];
    }

    /** Validates the product form and returns the columns to save, for both a new product and an edit. */
    public function buildData(Request $request, Restaurant $restaurant, ?MenuItem $product, ?string $forcedApproval = null): array
    {
        $serviceType = $restaurant->service_type ?? 'food';
        $isProductService = $serviceType !== 'food';

        $validated = $request->validate(array_merge([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'category_id' => [
                'nullable',
                Rule::exists('categories', 'id')->where('restaurant_id', $restaurant->id),
            ],
            'global_category_id' => ['nullable', Rule::exists('global_menu_categories', 'id')->where('service_type', $serviceType)],
            'global_subcategory_id' => ['nullable', Rule::exists('global_menu_categories', 'id')->where('service_type', $serviceType)],
            'cuisine_id' => ['nullable', 'exists:cuisines,id'],
            'brand_id' => [
                'nullable',
                Rule::exists('brands', 'id')->where('service_type', $serviceType),
            ],
            'price' => ['required', 'numeric', 'min:0'],
            'discounted_price' => ['nullable', 'numeric', 'min:0', 'lte:price'],
            'food_type' => ['nullable', Rule::in(['veg', 'egg', 'non_veg'])],
            'preparation_time' => ['nullable', 'integer', 'min:1', 'max:120'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'replacement_available' => ['nullable', 'boolean'],
            'replacement_policy' => ['nullable', 'string', 'max:2000'],
            'approval_status' => [$forcedApproval === null ? 'required' : 'nullable', Rule::in(['pending', 'approved', 'rejected'])],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:2048'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'is_recommended' => ['nullable', 'boolean'],
            'is_bestseller' => ['nullable', 'boolean'],
            'is_new' => ['nullable', 'boolean'],
            'is_spicy' => ['nullable', 'boolean'],
            'is_combo' => ['nullable', 'boolean'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['nullable', 'string', 'max:80'],
            'tags_text' => ['nullable', 'string', 'max:500'],
            'variants_text' => ['nullable', 'string'],
            'add_ons_text' => ['nullable', 'string'],
            'custom_fields' => ['nullable', 'array'],
            'custom_fields.*.key' => ['nullable', 'string', 'max:120'],
            'custom_fields.*.value' => ['nullable', 'string', 'max:500'],
            'color_variants' => ['nullable', 'array'],
            'color_variants.*.name' => ['nullable', 'string', 'max:120'],
            'color_variants.*.hex' => ['nullable', 'string', 'max:20'],
            'color_variants.*.price_mode' => ['nullable', 'in:same,custom'],
            'color_variants.*.price' => ['nullable', 'numeric', 'min:0'],
            'color_variants.*.existing_image' => ['nullable', 'string', 'max:2048'],
            'color_variants.*.is_available' => ['nullable', 'boolean'],
            'color_variant_images' => ['nullable', 'array'],
            'color_variant_images.*' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:2048'],
            'availability_schedule_text' => ['nullable', 'string'],
            'slug' => ['nullable', 'string', 'max:190'],
            'barcode' => ['nullable', 'string', 'max:64'],
            'unit' => ['nullable', 'string', 'max:40'],
            'seo_title' => ['nullable', 'string', 'max:190'],
            'seo_description' => ['nullable', 'string', 'max:400'],
            'attribute_set_id' => ['nullable', 'integer', 'exists:attribute_sets,id'],
            'gallery' => ['nullable', 'array', 'max:10'],
            'gallery.*' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:4096'],
            'gallery_urls_text' => ['nullable', 'string', 'max:4000'],
            'existing_images' => ['nullable', 'array'],
            'existing_images.*' => ['nullable', 'string', 'max:2048'],
            'attr' => ['nullable', 'array'],
        ], $this->menuCustomizationRules()));

        if ($forcedApproval !== null) {
            $validated['approval_status'] = $forcedApproval;
        }
        $validated['category_id'] = $this->resolveRestaurantCategoryId(
            $restaurant->id,
            $validated['category_id'] ?? null,
            $request->input('global_category_id'),
            $request->input('global_subcategory_id')
        );
        $validated['is_available'] = $request->boolean('is_available');
        $validated['track_inventory'] = $isProductService && $request->boolean('track_inventory');
        $validated['stock_quantity'] = $validated['track_inventory'] ? (int) ($validated['stock_quantity'] ?? 0) : null;
        $validated['food_type'] = $isProductService ? 'veg' : ($validated['food_type'] ?? $product?->food_type ?? 'veg');
        $validated['is_veg'] = $validated['food_type'] === 'veg';
        $validated['brand_id'] = $isProductService ? ($validated['brand_id'] ?? null) : null;
        $validated['cuisine_id'] = $isProductService ? null : ($validated['cuisine_id'] ?? null);
        $validated['replacement_available'] = $isProductService && $request->boolean('replacement_available');
        $validated['replacement_policy'] = $validated['replacement_available'] ? ($validated['replacement_policy'] ?? null) : null;
        $validated['is_recommended'] = $request->boolean('is_recommended');
        $validated['is_bestseller'] = $request->boolean('is_bestseller');
        $validated['is_new'] = $request->boolean('is_new');
        $validated['is_spicy'] = ! $isProductService && $request->boolean('is_spicy');
        $validated['is_combo'] = ! $isProductService && $request->boolean('is_combo');
        $validated['tags'] = $this->tagsFromRequest($request, $validated);
        $validated['variants'] = $this->normalizeOptionRows(
            $request->input('variants', $request->input('variants_text'))
        );
        $validated['add_ons'] = $this->normalizeOptionRows(
            $request->input('add_ons', $request->input('add_ons_text'))
        );
        $validated['custom_fields'] = $this->normalizeProductCustomFields($request->input('custom_fields', []))
            + $this->attributeFields($request->input('attr', []), $validated['attribute_set_id'] ?? null);
        $validated['slug'] = filled($validated['slug'] ?? null) ? Str::slug($validated['slug']) : Str::slug($validated['name']);
        $validated['color_variants'] = $isProductService ? $this->normalizeColorVariants($request) : [];
        $validated['availability_schedule'] = $this->parseAvailabilityScheduleText($request->input('availability_schedule_text'));

        $validated['images'] = $this->galleryFromRequest($request, $product);

        unset(
            $validated['tags_text'],
            $validated['variants_text'],
            $validated['add_ons_text'],
            $validated['availability_schedule_text'],
            $validated['global_category_id'],
            $validated['global_subcategory_id'],
            $validated['color_variant_images'],
            $validated['image'],
            $validated['image_url'],
            $validated['gallery'],
            $validated['gallery_urls_text'],
            $validated['existing_images'],
            $validated['attr']
        );

        return $validated;
    }

    /** @param array<int|string, mixed> $values attr[<attribute id>] => value(s) */
    public function attributeFields($values, $setId): array
    {
        if (! is_array($values) || ! $values) {
            return [];
        }
        $names = \App\Models\ProductAttribute::whereIn('id', array_keys($values))->pluck('name', 'id');
        $out = [];
        foreach ($values as $id => $value) {
            $name = $names[(int) $id] ?? null;
            $text = is_array($value) ? implode(', ', array_filter(array_map('trim', $value))) : trim((string) $value);
            if ($name && $text !== '') {
                $out[$name] = $text;
            }
        }

        return $out;
    }

    /** Pictures in order: the ones kept, then uploads, then a single upload or URL, then pasted URLs. The first is the main picture. */
    public function galleryFromRequest(Request $request, ?MenuItem $product): array
    {
        $kept = collect($request->input('existing_images', []))->filter()->values()->all();
        if ($product) {
            foreach (array_diff($product->images ?? [], $kept) as $removed) {
                $this->deleteStoredImage($removed);
            }
        }
        $images = $kept;
        foreach ((array) $request->file('gallery', []) as $file) {
            if ($file) {
                $images[] = MediaStorage::store($file, 'menu-items');
            }
        }
        if ($request->hasFile('image')) {
            array_unshift($images, MediaStorage::store($request->file('image'), 'menu-items'));
        } elseif ($request->filled('image_url')) {
            array_unshift($images, (string) $request->input('image_url'));
        }
        foreach (preg_split('/[\r\n]+/', (string) $request->input('gallery_urls_text', '')) as $url) {
            $url = trim($url);
            if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL)) {
                $images[] = $url;
            }
        }

        return array_values(array_unique($images));
    }

    public function globalCategoryOptions(string $serviceType)
    {
        return GlobalMenuCategory::query()
            ->where('service_type', $serviceType)
            ->where('is_active', true)
            ->whereNull('parent_id')
            ->with(['children' => fn ($query) => $query->where('is_active', true)->orderBy('display_order')->orderBy('name')])
            ->orderBy('display_order')
            ->orderBy('name')
            ->get();
    }

    public function resolveRestaurantCategoryId(int $restaurantId, ?int $categoryId, $globalCategoryId = null, $globalSubcategoryId = null): ?int
    {
        if (! $globalCategoryId && ! $globalSubcategoryId && $categoryId) {
            return $categoryId;
        }

        $serviceType = Restaurant::query()->whereKey($restaurantId)->value('service_type');
        $globalCategory = null;
        $globalSubcategory = null;
        $pricingCategory = null;
        $name = null;

        if (! $globalCategoryId && $globalSubcategoryId) {
            $globalSubcategory = GlobalMenuCategory::query()
                ->where('service_type', $serviceType)
                ->whereNotNull('parent_id')
                ->find($globalSubcategoryId);
            abort_unless($globalSubcategory, 422, 'Global subcategory must match this store service.');
            $globalCategoryId = $globalSubcategory->parent_id;
        }

        if ($globalCategoryId) {
            $globalCategory = GlobalMenuCategory::query()
                ->where('service_type', $serviceType)
                ->whereNull('parent_id')
                ->find($globalCategoryId);
            abort_unless($globalCategory, 422, 'Global category must match this store service.');

            $pricingCategory = $globalCategory;
            $name = $globalCategory->name;
            if ($globalSubcategoryId) {
                $globalSubcategory = GlobalMenuCategory::query()
                    ->where('service_type', $serviceType)
                    ->where('parent_id', $globalCategoryId)
                    ->find($globalSubcategoryId);
                abort_unless($globalSubcategory, 422, 'Global subcategory must match this store service.');

                $pricingCategory = $globalSubcategory;
                $name = "{$globalCategory->name} / {$globalSubcategory->name}";
            }
        }

        if (! $name) {
            return null;
        }

        return Category::firstOrCreate(
            ['restaurant_id' => $restaurantId, 'name' => $name],
            [
                'global_category_id' => $globalCategory?->id,
                'global_subcategory_id' => $globalSubcategory?->id,
                'tax_rate' => $pricingCategory?->tax_rate,
                'commission_rate' => $pricingCategory?->commission_rate,
                'display_order' => 0,
                'is_active' => true,
            ]
        )->id;
    }

    public function menuCustomizationRules(): array
    {
        return [
            'variants' => ['nullable', 'array'],
            'variants.*.name' => ['nullable', 'string', 'max:120'],
            'variants.*.price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.is_available' => ['nullable', 'boolean'],
            'variants.*.custom_fields_text' => ['nullable', 'string', 'max:1000'],
            'add_ons' => ['nullable', 'array'],
            'add_ons.*.name' => ['nullable', 'string', 'max:120'],
            'add_ons.*.price' => ['nullable', 'numeric', 'min:0'],
            'add_ons.*.is_available' => ['nullable', 'boolean'],
            'add_ons.*.custom_fields_text' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function tagsFromRequest(Request $request, array $data): array
    {
        $inputTags = $request->input('tags', []);
        if (! is_array($inputTags)) {
            $inputTags = [$inputTags];
        }

        $textTags = preg_split('/[,;\r\n]+/', (string) $request->input('tags_text', '')) ?: [];
        $tags = array_merge($inputTags, $textTags);

        foreach ([
            'is_bestseller' => 'bestseller',
            'is_recommended' => 'recommended',
            'is_new' => 'new',
            'is_spicy' => 'spicy',
            'is_combo' => 'combo',
        ] as $flag => $tag) {
            if (! empty($data[$flag])) {
                $tags[] = $tag;
            }
        }

        $normalized = [];
        foreach ($tags as $tag) {
            $tag = trim((string) $tag);
            if ($tag === '') {
                continue;
            }

            $key = mb_strtolower($tag);
            if (! array_key_exists($key, $normalized)) {
                $normalized[$key] = $tag;
            }
        }

        return array_values($normalized);
    }

    public function normalizeOptionRows($options): array
    {
        if (is_string($options)) {
            $decoded = json_decode($options, true);
            return is_array($decoded) ? $this->normalizeOptionRows($decoded) : $this->parseOptionText($options);
        }

        if (! is_array($options)) {
            return [];
        }

        return collect($options)
            ->map(function ($option) {
                if (is_string($option)) {
                    $name = trim($option);

                    return $name === '' ? null : [
                        'name' => $name,
                        'price' => 0,
                        'is_available' => true,
                        'custom_fields' => [],
                    ];
                }

                if (! is_array($option)) {
                    return null;
                }

                $name = trim((string) ($option['name'] ?? $option['label'] ?? ''));
                if ($name === '') {
                    return null;
                }

                return [
                    'name' => $name,
                    'price' => max(0, (float) ($option['price'] ?? $option['additional_price'] ?? 0)),
                    'is_available' => filter_var($option['is_available'] ?? true, FILTER_VALIDATE_BOOLEAN),
                    'custom_fields' => $this->normalizeCustomFields($option),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function parseOptionText(?string $text): array
    {
        if (! $text) {
            return [];
        }

        return collect(preg_split('/\r\n|\r|\n/', $text))
            ->map(fn ($line) => trim($line))
            ->filter()
            ->map(function ($line) {
                [$name, $price] = array_pad(explode('|', $line, 2), 2, 0);
                return [
                    'name' => trim($name),
                    'price' => max(0, (float) trim((string) $price)),
                    'is_available' => true,
                    'custom_fields' => [],
                ];
            })
            ->filter(fn ($item) => $item['name'] !== '')
            ->values()
            ->all();
    }

    public function normalizeCustomFields(array $option): array
    {
        $fields = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) ($option['custom_fields_text'] ?? '')) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            [$key, $value] = array_pad(preg_split('/[:=|]/', $line, 2), 2, '');
            $key = trim((string) $key);
            $value = trim((string) $value);

            if ($key !== '' && $value !== '') {
                $fields[$key] = $value;
            }
        }

        return $fields;
    }

    public function normalizeProductCustomFields($rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $fields = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $key = trim((string) ($row['key'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));

            if ($key !== '' && $value !== '') {
                $fields[$key] = $value;
            }
        }

        return $fields;
    }

    public function normalizeColorVariants(Request $request): array
    {
        $rows = $request->input('color_variants', []);
        if (! is_array($rows)) {
            return [];
        }

        return collect($rows)
            ->map(function ($row, $index) use ($request) {
                if (! is_array($row)) {
                    return null;
                }

                $name = trim((string) ($row['name'] ?? ''));
                if ($name === '') {
                    return null;
                }

                $image = trim((string) ($row['existing_image'] ?? ''));
                if ($request->hasFile("color_variant_images.$index")) {
                    $image = MediaStorage::store($request->file("color_variant_images.$index"), 'menu-items/color-variants');
                }

                $priceMode = ($row['price_mode'] ?? 'same') === 'custom' ? 'custom' : 'same';

                return [
                    'name' => $name,
                    'hex' => trim((string) ($row['hex'] ?? '')),
                    'image' => $image ?: null,
                    'price_mode' => $priceMode,
                    'price' => $priceMode === 'custom' ? max(0, (float) ($row['price'] ?? 0)) : null,
                    'is_available' => filter_var($row['is_available'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function parseAvailabilityScheduleText(?string $text): array
    {
        if (! $text) {
            return [];
        }

        return collect(preg_split('/\r\n|\r|\n/', $text))
            ->map(fn ($line) => trim($line))
            ->filter()
            ->map(function ($line) {
                [$label, $start, $end, $days] = array_pad(array_map('trim', explode('|', $line)), 4, '');

                if (! $end) {
                    $end = $start;
                    $start = $label;
                    $label = '';
                }

                if (! preg_match('/^\d{1,2}:\d{2}$/', $start) || ! preg_match('/^\d{1,2}:\d{2}$/', $end)) {
                    return null;
                }

                return [
                    'label' => $label,
                    'start' => $start,
                    'end' => $end,
                    'days' => $days
                        ? array_values(array_filter(array_map(fn ($day) => strtolower(trim($day)), explode(',', $days))))
                        : [],
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function resolveImagesFromRequest(Request $request): array
    {
        if ($request->hasFile('image')) {
            return [MediaStorage::store($request->file('image'), 'menu-items')];
        }

        if ($request->filled('image_url')) {
            return [(string) $request->input('image_url')];
        }

        return [];
    }

    public function deleteStoredImage(?string $image): void
    {
        if (! $image || Str::startsWith($image, ['http://', 'https://'])) {
            return;
        }

        MediaStorage::delete($image);
    }
}
