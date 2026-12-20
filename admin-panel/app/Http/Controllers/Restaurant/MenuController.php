<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Restaurant\Concerns\ResolvesRestaurantContext;
use App\Models\Brand;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\Category;
use App\Models\Cuisine;
use App\Models\GlobalMenuCategory;
use App\Models\MasterMenuItem;
use App\Services\CatalogProductForm;
use App\Services\MediaStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

class MenuController extends Controller
{
    use ResolvesRestaurantContext;

    public function index(Request $request)
    {
        $restaurant = $this->currentRestaurant();
        
        if (!$restaurant) {
            return redirect()->route('restaurant.settings.index')->with('error', 'Please complete your store profile first.');
        }
        
        $search = trim((string) $request->input('search', ''));
        $categoryId = $request->integer('category_id') ?: null;
        $availability = (string) $request->input('availability', 'all');
        $source = (string) $request->input('source', 'all');

        $baseQuery = MenuItem::query()->where('restaurant_id', $restaurant->id);
        $stats = [
            'total' => (clone $baseQuery)->count(),
            'available' => (clone $baseQuery)->where('is_available', true)->count(),
            'unavailable' => (clone $baseQuery)->where('is_available', false)->count(),
            'pending' => (clone $baseQuery)->where('approval_status', 'pending')->count(),
        ];

        $menuItems = $baseQuery
            ->with(['category', 'brand'])
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhereHas('brand', fn ($brand) => $brand->where('name', 'like', "%{$search}%"));
            }))
            ->when($categoryId, fn ($query) => $query->where('category_id', $categoryId))
            ->when($availability === 'available', fn ($query) => $query->where('is_available', true))
            ->when($availability === 'unavailable', fn ($query) => $query->where('is_available', false))
            ->when($source !== 'all', fn ($query) => $query->where('item_source', $source))
            ->latest('updated_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $categories = (new \App\Services\StoreCategoryForm())->tree($restaurant->id);

        return view('restaurant.menu.index', compact(
            'menuItems', 'restaurant', 'categories', 'stats', 'search',
            'categoryId', 'availability', 'source'
        ));
    }
    
    public function create()
    {
        $restaurant = $this->currentRestaurant();

        if (!$restaurant) {
            return redirect()->route('restaurant.settings.index')->with('error', 'Please complete your store profile first.');
        }

        $pending = $restaurant->service_type === 'grocery' ? 'pending' : 'approved';

        return $this->wizard(new MenuItem(['is_available' => true, 'approval_status' => $pending, 'food_type' => 'veg']), $restaurant);
    }

    /** The same product form the admin panel uses, for this store's own service. */
    private function wizard(MenuItem $product, Restaurant $restaurant)
    {
        $serviceType = $restaurant->service_type ?: 'food';
        $globalMenuItems = $product->exists
            ? collect()
            : MasterMenuItem::where('is_active', true)->where('service_type', $serviceType)->orderBy('category_name')->orderBy('name')->get();

        return view('restaurant.menu.wizard', [
            'product' => $product,
            'restaurant' => $restaurant,
            'serviceType' => $serviceType,
            'globalMenuItems' => $globalMenuItems,
        ] + [
            // the store's own categories and subcategories, each filed under an admin category
            'categories' => (new \App\Services\StoreCategoryForm())->tree($restaurant->id),
        ] + (new CatalogProductForm())->wizardData($restaurant, $serviceType));
    }

    /** A product always sits in one of the store's own categories; the admin category and (for food) the cuisine follow from it. */
    private function ownCategory(Request $request, Restaurant $restaurant): Category
    {
        $request->validate([
            'category_id' => ['required', Rule::exists('categories', 'id')->where('restaurant_id', $restaurant->id)],
        ], ['category_id.required' => 'Choose one of your categories. Create one first if you have none.']);

        return Category::where('restaurant_id', $restaurant->id)->findOrFail($request->input('category_id'));
    }

    public function show($id)
    {
        $restaurant = $this->currentRestaurant();
        abort_unless($restaurant, 404);

        $product = MenuItem::where('restaurant_id', $restaurant->id)->with(['category', 'brand', 'cuisine'])->findOrFail($id);

        return view('restaurant.menu.show', ['product' => $product, 'restaurant' => $restaurant, 'serviceType' => $restaurant->service_type ?: 'food']);
    }

    public function store(Request $request)
    {
        $restaurant = $this->currentRestaurant();

        if (!$restaurant) {
            return redirect()->back()->with('error', 'Store not found.');
        }

        $grocery = $restaurant->service_type === 'grocery';
        $own = $this->ownCategory($request, $restaurant);
        $data = (new CatalogProductForm())->buildData($request, $restaurant, null, $grocery ? 'pending' : 'approved');
        if (($restaurant->service_type ?: 'food') === 'food' && empty($data['cuisine_id'])) {
            $data['cuisine_id'] = $own->cuisine_id;
        }

        if ($restaurant->is_pure_veg && ($data['food_type'] ?? 'veg') !== 'veg') {
            return back()->withInput()->with('error', 'Pure veg stores can only create vegetarian menu items.');
        }

        $item = MenuItem::create($data + ['restaurant_id' => $restaurant->id, 'item_source' => 'custom']);

        return redirect()->route('restaurant.menu.show', $item->id)->with('success', $grocery
            ? 'Product submitted for admin approval.'
            : 'Menu item added successfully!');
    }

    public function importFromGlobal(Request $request)
    {
        $restaurant = $this->currentRestaurant();

        if (!$restaurant) {
            return redirect()->back()->with('error', 'Store not found.');
        }

        $validated = $request->validate(array_merge([
            'master_menu_item_id' => 'required|exists:master_menu_items,id',
            'price' => 'required|numeric|min:0',
            'discounted_price' => 'nullable|numeric|min:0',
            'preparation_time' => 'nullable|integer|min:1|max:120',
            'track_inventory' => 'nullable|boolean',
            'stock_quantity' => 'nullable|integer|min:0',
            'sku' => 'nullable|string|max:100',
            'replacement_available' => 'nullable|boolean',
            'replacement_policy' => 'nullable|string|max:2000',
            'is_available' => 'nullable|boolean',
            'variants_text' => 'nullable|string',
            'add_ons_text' => 'nullable|string',
            'availability_schedule_text' => 'nullable|string',
        ], $this->menuCustomizationRules()));

        $master = MasterMenuItem::where('is_active', true)
            ->where('service_type', $restaurant->service_type)
            ->findOrFail($validated['master_menu_item_id']);

        if ($restaurant->is_pure_veg && $master->food_type !== 'veg') {
            return back()->withInput()->with('error', 'Pure veg stores can only import vegetarian menu items.');
        }

        $categoryId = $this->ownCategory($request, $restaurant)->id;

        MenuItem::updateOrCreate(
            [
                'restaurant_id' => $restaurant->id,
                'master_menu_item_id' => $master->id,
            ],
            [
                'item_source' => 'global',
                'category_id' => $categoryId,
                'brand_id' => $restaurant->service_type !== 'food' ? $master->brand_id : null,
                'sku' => $validated['sku'] ?? null,
                'name' => $master->name,
                'description' => $master->description,
                'price' => $validated['price'],
                'discounted_price' => $validated['discounted_price'] ?? null,
                'images' => $master->images ?? [],
                'food_type' => $restaurant->service_type !== 'food' ? 'veg' : $master->food_type,
                'is_veg' => $restaurant->service_type !== 'food' || $master->food_type === 'veg',
                'is_available' => $request->has('is_available'),
                'track_inventory' => $restaurant->service_type !== 'food' && $request->has('track_inventory'),
                'stock_quantity' => ($restaurant->service_type !== 'food' && $request->has('track_inventory'))
                    ? (int) ($validated['stock_quantity'] ?? 0)
                    : null,
                'replacement_available' => $restaurant->service_type !== 'food' && $request->has('replacement_available'),
                'replacement_policy' => ($restaurant->service_type !== 'food' && $request->has('replacement_available'))
                    ? ($validated['replacement_policy'] ?? null)
                    : null,
                'preparation_time' => $validated['preparation_time'] ?? $master->preparation_time ?? 15,
                'variants' => $request->has('variants') || $request->has('variants_text')
                    ? $this->normalizeOptionRows($request->input('variants', $request->input('variants_text')))
                    : ($master->variants ?? []),
                'add_ons' => $request->has('add_ons') || $request->has('add_ons_text')
                    ? $this->normalizeOptionRows($request->input('add_ons', $request->input('add_ons_text')))
                    : ($master->add_ons ?? []),
                'availability_schedule' => $this->parseAvailabilityScheduleText($request->input('availability_schedule_text')),
                'approval_status' => 'approved',
            ]
        );

        return redirect()->route('restaurant.menu.index')->with('success', "{$master->name} added from the global menu.");
    }
    
    public function edit($id)
    {
        $restaurant = $this->currentRestaurant();

        if (!$restaurant) {
            return redirect()->route('restaurant.settings.index')->with('error', 'Please complete your store profile first.');
        }

        $menuItem = MenuItem::where('restaurant_id', $restaurant->id)->findOrFail($id);

        return $this->wizard($menuItem, $restaurant);
    }

    public function update(Request $request, $id)
    {
        $restaurant = $this->currentRestaurant();

        if (!$restaurant) {
            return redirect()->back()->with('error', 'Store not found.');
        }

        $menuItem = MenuItem::where('restaurant_id', $restaurant->id)->findOrFail($id);
        $own = $this->ownCategory($request, $restaurant);
        $data = (new CatalogProductForm())->buildData($request, $restaurant, $menuItem, $menuItem->approval_status ?: 'approved');
        if (($restaurant->service_type ?: 'food') === 'food' && empty($data['cuisine_id'])) {
            $data['cuisine_id'] = $own->cuisine_id;
        }

        if ($restaurant->is_pure_veg && ($data['food_type'] ?? 'veg') !== 'veg') {
            return back()->withInput()->with('error', 'Pure veg stores can only create vegetarian menu items.');
        }

        $menuItem->update($data);

        return redirect()->route('restaurant.menu.show', $menuItem->id)->with('success', 'Saved.');
    }

    public function downloadTemplate()
    {
        $restaurant = $this->currentRestaurant();
        abort_unless($restaurant, 404);
        $filename = 'menu-upload-template.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        if ($restaurant->service_type !== 'food') {
            $columns = ['Name', 'Description', 'Price', 'Discounted Price', 'Category', 'Sub Category', 'Brand', 'SKU', 'Is Available', 'Track Inventory', 'Stock Quantity'];
            $sampleRow = ['Aashirvaad Atta 5 kg', 'Whole wheat flour family pack', '315', '299', 'Staples', 'Flour', 'Aashirvaad', 'ATTA-5KG', 'Yes', 'Yes', '40'];
        } else {
            $columns = ['Name', 'Description', 'Price', 'Discounted Price', 'Category', 'Sub Category', 'Food Type', 'Is Available', 'Preparation Time'];
            $sampleRow = ['Paneer Tikka', 'Smoky tandoori paneer', '250', '225', 'Starters', 'Tandoor', 'veg', 'Yes', '25'];
        }

        $callback = function() use ($columns, $sampleRow) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $columns);
            fputcsv($handle, $sampleRow);
            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function bulkUpload(Request $request)
    {
        $restaurant = $this->currentRestaurant();
        if (!$restaurant) {
            return redirect()->route('restaurant.menu.index')->with('error', 'Store not found.');
        }

        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt,xlsx,xls|max:5120',
        ]);

        $rows = $this->readUploadedRows($request->file('csv_file'));
        if (empty($rows)) {
            return redirect()->route('restaurant.menu.index')->with('error', 'Uploaded file is empty or incorrectly formatted.');
        }

        $header = array_keys($rows[0]);

        $expectedColumns = ['name', 'description', 'price', 'discounted_price', 'category', 'is_available'];
        if ($restaurant->service_type === 'food') {
            $expectedColumns[] = 'food_type';
        }
        $missingColumns = array_diff($expectedColumns, $header);

        if (!empty($missingColumns)) {
            return redirect()->route('restaurant.menu.index')->with('error', 'CSV is missing required columns: ' . implode(', ', $missingColumns));
        }

        $createdItems = 0;
        $errors = [];
        $rowNumber = 1;

        foreach ($rows as $record) {
            $rowNumber++;
            $record = array_map(function ($value) {
                return is_string($value) ? trim($value) : $value;
            }, $record);

            $validator = Validator::make($record, [
                'name' => 'required|string|max:255',
                'description' => 'nullable|string',
                'price' => 'required|numeric|min:0',
                'discounted_price' => 'nullable|numeric|min:0',
                'category' => 'nullable|string|max:255',
                'sub_category' => 'nullable|string|max:255',
                'subcategory' => 'nullable|string|max:255',
                'food_type' => 'nullable|string',
                'is_available' => 'nullable|string',
                'track_inventory' => 'nullable|string',
                'stock_quantity' => 'nullable|integer|min:0',
                'brand' => 'nullable|string|max:255',
                'sku' => 'nullable|string|max:100',
                'preparation_time' => 'nullable|numeric|min:1|max:120',
            ]);

            if ($validator->fails()) {
                $errors[] = "Row {$rowNumber}: " . implode(', ', $validator->errors()->all());
                continue;
            }

            $categoryId = null;
            $subCategoryName = trim((string) ($record['sub_category'] ?? $record['subcategory'] ?? ''));
            if (!empty($record['category']) || $subCategoryName !== '') {
                $categoryName = trim($record['category']);
                $categoryName = $categoryName !== '' && $subCategoryName !== ''
                    ? "{$categoryName} / {$subCategoryName}"
                    : ($categoryName ?: $subCategoryName);
                $category = Category::firstOrCreate(
                    ['restaurant_id' => $restaurant->id, 'name' => $categoryName],
                    ['display_order' => 0, 'is_active' => true]
                );
                $categoryId = $category->id;
            }

            $foodType = strtolower(trim($record['food_type'] ?? 'veg'));
            $foodType = in_array($foodType, ['veg', 'egg', 'non_veg'], true) ? $foodType : 'veg';
            if ($restaurant->is_pure_veg && $foodType !== 'veg') {
                $errors[] = "Row {$rowNumber}: Pure veg stores can only import vegetarian items.";
                continue;
            }
            $isVeg = $foodType === 'veg';
            $isAvailable = Str::of(strtolower($record['is_available'] ?? 'yes'))->contains(['1', 'yes', 'true', 'y', 'on']);
            $trackInventory = $restaurant->service_type !== 'food'
                && Str::of(strtolower($record['track_inventory'] ?? 'no'))->contains(['1', 'yes', 'true', 'y', 'on']);

            MenuItem::create([
                'restaurant_id' => $restaurant->id,
                'category_id' => $categoryId,
                'brand_id' => $this->resolveBrandIdFromName($restaurant->service_type, $record['brand'] ?? null),
                'sku' => $record['sku'] ?? null,
                'name' => $record['name'],
                'description' => $record['description'] ?: null,
                'price' => (float) $record['price'],
                'discounted_price' => $record['discounted_price'] !== '' ? (float) $record['discounted_price'] : null,
                'is_veg' => $isVeg,
                'food_type' => $foodType,
                'is_available' => $isAvailable,
                'track_inventory' => $trackInventory,
                'stock_quantity' => $trackInventory ? (int) ($record['stock_quantity'] ?? 0) : null,
                'preparation_time' => $record['preparation_time'] ? (int) $record['preparation_time'] : null,
                'images' => [],
                'item_source' => 'custom',
                'approval_status' => $restaurant->service_type === 'grocery' ? 'pending' : 'approved',
            ]);

            $createdItems++;
        }

        $message = "Imported {$createdItems} menu item" . ($createdItems === 1 ? '' : 's') . ".";
        $redirect = redirect()->route('restaurant.menu.index')->with('success', $message);

        if (!empty($errors)) {
            $redirect = $redirect->with('upload_errors', $errors);
        }

        return $redirect;
    }
    
    public function destroy($id)
    {
        $restaurant = $this->currentRestaurant();
        
        if (!$restaurant) {
            return redirect()->back()->with('error', 'Store not found.');
        }
        
        $menuItem = MenuItem::where('restaurant_id', $restaurant->id)->findOrFail($id);
        $menuItem->delete();
        
        return redirect()->route('restaurant.menu.index')->with('success', 'Menu item deleted successfully!');
    }
    
    public function toggleAvailability($id)
    {
        $restaurant = $this->currentRestaurant();
        
        if (!$restaurant) {
            return response()->json(['success' => false, 'message' => 'Store not found']);
        }
        
        $menuItem = MenuItem::where('restaurant_id', $restaurant->id)->findOrFail($id);
        $menuItem->update(['is_available' => !$menuItem->is_available]);
        
        return response()->json(['success' => true, 'is_available' => $menuItem->is_available]);
    }

    private function globalCategoryOptions(string $serviceType)
    {
        return GlobalMenuCategory::active()
            ->where('service_type', $serviceType)
            ->parents()
            ->with(['children' => fn ($query) => $query->active()])
            ->orderBy('display_order')
            ->orderBy('name')
            ->get();
    }

    private function brandOptions(string $serviceType)
    {
        return Brand::query()
            ->where('service_type', $serviceType)
            ->active()
            ->orderBy('display_order')
            ->orderBy('name')
            ->get();
    }

    private function resolveBrandIdFromName(string $serviceType, ?string $name): ?int
    {
        if ($serviceType === 'food' || ! $name || trim($name) === '') {
            return null;
        }

        return Brand::query()
            ->where('service_type', $serviceType)
            ->where('name', trim($name))
            ->value('id');
    }

    private function resolveRestaurantCategoryId(int $restaurantId, ?int $categoryId = null, ?int $globalCategoryId = null, ?int $globalSubcategoryId = null, ?string $fallbackName = null): ?int
    {
        if ($categoryId) {
            abort_unless(
                Category::query()->where('restaurant_id', $restaurantId)->whereKey($categoryId)->exists(),
                422,
                'Category must belong to this store.'
            );

            return $categoryId;
        }

        $serviceType = Restaurant::query()->whereKey($restaurantId)->value('service_type');
        $name = $fallbackName;
        $pricingCategory = null;
        if ($globalCategoryId) {
            $globalCategory = GlobalMenuCategory::active()
                ->when($serviceType, fn ($query) => $query->where('service_type', $serviceType))
                ->find($globalCategoryId);
            abort_unless($globalCategory, 422, 'Global category must match this store service.');
            abort_unless($globalCategory->parent_id === null, 422, 'Global category must be a parent category.');

            $pricingCategory = $globalCategory;
            $name = $globalCategory?->name;
            if ($globalSubcategoryId) {
                $globalSubcategory = GlobalMenuCategory::active()
                    ->when($serviceType, fn ($query) => $query->where('service_type', $serviceType))
                    ->where('parent_id', $globalCategoryId)
                    ->find($globalSubcategoryId);
                abort_unless($globalSubcategory, 422, 'Global subcategory must match this store service.');

                $pricingCategory = $globalSubcategory;
                $name = "{$globalCategory->name} / {$globalSubcategory->name}";
            }
        }

        if (!$name) {
            return null;
        }

        return Category::firstOrCreate(
            ['restaurant_id' => $restaurantId, 'name' => $name],
            [
                'global_category_id' => $pricingCategory?->id,
                'tax_rate' => $pricingCategory?->tax_rate,
                'commission_rate' => $pricingCategory?->commission_rate,
                'display_order' => 0,
                'is_active' => true,
            ]
        )->id;
    }
    private function parseOptionText(?string $text): array
    {
        if (!$text) {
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
                ];
            })
            ->filter(fn ($item) => $item['name'] !== '')
            ->values()
            ->all();
    }

    private function menuCustomizationRules(): array
    {
        return [
            'variants' => 'nullable|array',
            'variants.*.name' => 'nullable|string|max:120',
            'variants.*.price' => 'nullable|numeric|min:0',
            'variants.*.is_available' => 'nullable|boolean',
            'variants.*.custom_fields_text' => 'nullable|string|max:1000',
            'add_ons' => 'nullable|array',
            'add_ons.*.name' => 'nullable|string|max:120',
            'add_ons.*.price' => 'nullable|numeric|min:0',
            'add_ons.*.is_available' => 'nullable|boolean',
            'add_ons.*.custom_fields_text' => 'nullable|string|max:1000',
        ];
    }

    private function tagsFromRequest(Request $request, array $data): array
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

    private function normalizeOptionRows($options): array
    {
        if (is_string($options)) {
            $decoded = json_decode($options, true);
            return is_array($decoded) ? $this->normalizeOptionRows($decoded) : $this->parseOptionText($options);
        }

        if (!is_array($options)) {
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

                if (!is_array($option)) {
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

    private function normalizeCustomFields(array $option): array
    {
        $fields = [];

        if (isset($option['custom_fields']) && is_array($option['custom_fields'])) {
            foreach ($option['custom_fields'] as $key => $value) {
                if (is_scalar($value) && trim((string) $key) !== '') {
                    $fields[trim((string) $key)] = trim((string) $value);
                }
            }
        }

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

    private function parseAvailabilityScheduleText(?string $text): array
    {
        if (!$text) {
            return [];
        }

        return collect(preg_split('/\r\n|\r|\n/', $text))
            ->map(fn ($line) => trim($line))
            ->filter()
            ->map(function ($line) {
                [$label, $start, $end, $days] = array_pad(array_map('trim', explode('|', $line)), 4, '');

                if (!$end) {
                    $end = $start;
                    $start = $label;
                    $label = '';
                }

                if (!preg_match('/^\d{1,2}:\d{2}$/', $start) || !preg_match('/^\d{1,2}:\d{2}$/', $end)) {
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

    private function readUploadedRows($file): array
    {
        $sheet = IOFactory::load($file->getRealPath())
            ->getActiveSheet()
            ->toArray(null, true, true, false);
        $header = array_shift($sheet);

        if (!$header) {
            return [];
        }

        $header = array_map(function ($column) {
            return Str::of((string) $column)->trim()->lower()->replace([' ', '-'], '_')->toString();
        }, $header);

        $rows = [];
        foreach ($sheet as $row) {
            if (empty(array_filter($row, fn ($value) => $value !== null && $value !== ''))) {
                continue;
            }

            $rows[] = array_combine($header, array_pad($row, count($header), null));
        }

        return $rows;
    }

    private function normalizeProductCustomFields($rows): array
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

    private function normalizeColorVariants(Request $request, array $existing = []): array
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

    private function resolveImagesFromRequest(Request $request): array
    {
        if ($request->hasFile('image')) {
            $path = MediaStorage::store($request->file('image'), 'menu-items');

            return [$path];
        }

        if ($request->filled('image_url')) {
            return [(string) $request->input('image_url')];
        }

        return [];
    }

    private function deleteStoredImage(?string $image): void
    {
        if (! $image || Str::startsWith($image, ['http://', 'https://'])) {
            return;
        }

        MediaStorage::delete($image);
    }
}
