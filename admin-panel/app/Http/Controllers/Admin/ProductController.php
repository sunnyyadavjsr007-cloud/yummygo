<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\Category;
use App\Models\Brand;
use App\Models\Cuisine;
use App\Models\GlobalMenuCategory;
use App\Models\Service;
use App\Services\CatalogProductForm;
use App\Services\MediaStorage;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    private CatalogProductForm $form;

    public function __construct()
    {
        $this->form = new CatalogProductForm();
    }

    public function index(Request $request): View
    {
        $services = $this->serviceOptions();
        $serviceType = $this->resolveServiceType($request->string('service_type', 'all')->toString(), allowAll: true);
        $approval = $request->input('approval_status', 'approved');
        $storeId = $request->integer('store_id') ?: null;
        $search = trim((string) $request->input('search', ''));

        $products = MenuItem::query()
            ->with(['restaurant', 'category', 'brand'])
            ->whereHas('restaurant', function ($query) use ($serviceType, $storeId) {
                if ($serviceType !== 'all') {
                    $query->where('service_type', $serviceType);
                }
                if ($storeId) {
                    $query->whereKey($storeId);
                }
            })
            ->when($approval !== 'all', fn ($query) => $query->where('approval_status', $approval))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($nested) use ($search) {
                    $nested->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhereHas('restaurant', fn ($store) => $store->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('brand', fn ($brand) => $brand->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $stores = Restaurant::query()
            ->when($serviceType !== 'all', fn ($query) => $query->where('service_type', $serviceType))
            ->orderBy('name')
            ->get(['id', 'name', 'service_type']);

        return view('admin.products.index', compact(
            'products',
            'stores',
            'serviceType',
            'approval',
            'storeId',
            'search',
            'services'
        ));
    }

    public function create(Request $request): View
    {
        $services = $this->serviceOptions();
        $serviceType = $this->resolveServiceType($request->string('service_type', '')->toString());
        $stores = Restaurant::query()->where('service_type', $serviceType)->orderBy('name')->get(['id', 'name', 'service_type']);
        $restaurant = $stores->firstWhere('id', $request->integer('store_id')) ?? $stores->first();

        return $this->wizard(new MenuItem(['is_available' => true, 'approval_status' => 'approved', 'food_type' => 'veg']), $restaurant, $serviceType, $services, $stores);
    }

    public function store(Request $request): RedirectResponse
    {
        $restaurant = Restaurant::query()->findOrFail($request->validate(['restaurant_id' => ['required', 'integer', 'exists:restaurants,id']])['restaurant_id']);
        $data = $this->form->buildData($request, $restaurant, null);
        $product = MenuItem::create($data + ['restaurant_id' => $restaurant->id, 'item_source' => 'admin']);

        return redirect()->route('admin.products.show', $product)->with('success', 'Product created.');
    }

    public function show(MenuItem $product): View
    {
        $product->load(['restaurant', 'category', 'brand', 'cuisine']);
        $reviewCount = \Illuminate\Support\Facades\Schema::hasColumn('reviews', 'menu_item_id') ? \App\Models\Review::where('menu_item_id', $product->id)->count() : 0;

        return view('admin.products.show', ['product' => $product, 'serviceType' => $product->restaurant?->service_type ?? 'food', 'reviewCount' => $reviewCount]);
    }

    public function destroy(MenuItem $product): RedirectResponse
    {
        $service = $product->restaurant?->service_type;
        $product->delete();

        return redirect()->route('admin.products.index', array_filter(['service_type' => $service]))->with('success', 'Product deleted.');
    }

    public function edit(MenuItem $product): View
    {
        $product->load(['restaurant', 'category', 'brand']);
        $restaurant = $product->restaurant;
        $serviceType = $restaurant?->service_type ?? 'food';
        $stores = Restaurant::query()->where('service_type', $serviceType)->orderBy('name')->get(['id', 'name', 'service_type']);

        return $this->wizard($product, $restaurant, $serviceType, $this->serviceOptions(), $stores);
    }

    private function wizard(MenuItem $product, ?Restaurant $restaurant, string $serviceType, $services, $stores): View
    {
        $isFood = $serviceType === 'food';

        return view('admin.products.wizard', [
            'product' => $product,
            'restaurant' => $restaurant,
            'serviceType' => $serviceType,
            'services' => $services,
            'stores' => $stores,
            'categories' => $restaurant ? Category::query()->where('restaurant_id', $restaurant->id)->orderBy('display_order')->orderBy('name')->get() : collect(),
            'brands' => $isFood ? collect() : Brand::query()->where('service_type', $serviceType)->orderBy('is_active', 'desc')->orderBy('name')->get(),
            'cuisines' => $isFood ? Cuisine::query()->where('is_active', true)->orderBy('display_order')->orderBy('name')->get() : collect(),
            'globalCategories' => $this->form->globalCategoryOptions($serviceType),
            'attributeSets' => \App\Models\AttributeSet::query()->where('is_active', true)->where(fn ($q) => $q->whereNull('service_type')->orWhere('service_type', $serviceType))->orderBy('name')->get(),
            'attributes' => \App\Models\ProductAttribute::query()->where('is_active', true)->forService($serviceType)->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, MenuItem $product): RedirectResponse
    {
        $product->loadMissing('restaurant');
        abort_unless($product->restaurant, 404);

        $product->update($this->form->buildData($request, $product->restaurant, $product));

        return redirect()->route('admin.products.show', $product)->with('success', 'Product updated successfully.');
    }

    private function serviceOptions()
    {
        return Service::query()
            ->whereIn('slug', Service::CATEGORY_ENABLED_SLUGS)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['name', 'slug', 'header_color']);
    }

    private function resolveServiceType(?string $serviceType, bool $allowAll = false): string
    {
        $serviceType = trim((string) $serviceType);
        if ($allowAll && ($serviceType === '' || $serviceType === 'all')) {
            return 'all';
        }

        if ($serviceType !== '' && in_array($serviceType, Service::CATEGORY_ENABLED_SLUGS, true) && Service::query()->where('slug', $serviceType)->exists()) {
            return $serviceType;
        }

        return Service::query()
            ->whereIn('slug', Service::CATEGORY_ENABLED_SLUGS)
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN slug = 'grocery' THEN 0 ELSE 1 END")
            ->orderBy('sort_order')
            ->value('slug') ?: 'grocery';
    }

}
