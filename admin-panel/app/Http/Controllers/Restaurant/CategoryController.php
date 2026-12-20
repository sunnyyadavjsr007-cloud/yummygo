<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Restaurant\Concerns\ResolvesRestaurantContext;
use App\Models\Category;
use App\Models\Cuisine;
use App\Models\Restaurant;
use App\Services\CatalogProductForm;
use App\Services\MediaStorage;
use App\Services\StoreCategoryForm;
use Illuminate\Http\Request;

/**
 * A store's OWN categories and subcategories. Each is filed under an admin category (and optionally subcategory) and, for a
 * restaurant, mapped to a cuisine. They are shown inside this store only: its page and its menu filter.
 */
class CategoryController extends Controller
{
    use ResolvesRestaurantContext;

    public function index(Request $request)
    {
        $restaurant = $this->currentRestaurant();
        abort_unless($restaurant, 404);

        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', '');

        $rows = (new StoreCategoryForm())->tree($restaurant->id);
        $counts = Category::where('restaurant_id', $restaurant->id)->withCount('menuItems')->pluck('menu_items_count', 'id');
        $totals = ['main' => $rows->whereNull('parent_id')->count(), 'sub' => $rows->whereNotNull('parent_id')->count(), 'off' => $rows->where('is_active', false)->count()];

        $rows = $rows
            ->when($search !== '', fn ($c) => $c->filter(fn ($r) => mb_stripos($r->name, $search) !== false || mb_stripos((string) $r->parent?->name, $search) !== false))
            ->when($status === 'active', fn ($c) => $c->where('is_active', true))
            ->when($status === 'off', fn ($c) => $c->where('is_active', false))
            ->values();

        $global = \App\Models\GlobalMenuCategory::whereIn('id', $rows->pluck('global_category_id')->merge($rows->pluck('global_subcategory_id'))->filter()->unique())->pluck('name', 'id');
        $cuisines = Cuisine::whereIn('id', $rows->pluck('cuisine_id')->filter()->unique())->pluck('name', 'id');

        return view('restaurant.categories.index', [
            'restaurant' => $restaurant, 'rows' => $rows, 'counts' => $counts, 'totals' => $totals, 'search' => $search, 'status' => $status,
            'global' => $global, 'cuisines' => $cuisines, 'serviceType' => $restaurant->service_type ?: 'food',
        ]);
    }

    public function create(Request $request)
    {
        $restaurant = $this->currentRestaurant();
        abort_unless($restaurant, 404);

        $category = new Category(['is_active' => true, 'display_order' => 0]);
        if ($parent = Category::where('restaurant_id', $restaurant->id)->whereNull('parent_id')->find($request->integer('parent_id'))) {
            $category->parent_id = $parent->id;
            $category->global_category_id = $parent->global_category_id;
            $category->global_subcategory_id = $parent->global_subcategory_id;
            $category->cuisine_id = $parent->cuisine_id;
        }

        return view('restaurant.categories.form', $this->formData($restaurant, $category));
    }

    public function edit($id)
    {
        $restaurant = $this->currentRestaurant();
        abort_unless($restaurant, 404);

        return view('restaurant.categories.form', $this->formData($restaurant, Category::where('restaurant_id', $restaurant->id)->findOrFail($id)));
    }

    public function show($id)
    {
        $restaurant = $this->currentRestaurant();
        abort_unless($restaurant, 404);

        $category = Category::where('restaurant_id', $restaurant->id)->withCount('menuItems')->with(['parent', 'children', 'cuisine', 'globalCategory', 'globalSubcategory'])->findOrFail($id);

        return view('restaurant.categories.show', [
            'restaurant' => $restaurant, 'category' => $category, 'products' => $category->menuItems()->latest()->limit(20)->get(),
            'serviceType' => $restaurant->service_type ?: 'food',
        ]);
    }

    public function store(Request $request)
    {
        $restaurant = $this->currentRestaurant();

        if (! $restaurant) {
            return redirect()->back()->with('error', 'No store found. Please create a store first.');
        }

        $category = Category::create((new StoreCategoryForm())->data($request, $restaurant, null) + ['restaurant_id' => $restaurant->id]);

        return redirect()->route('restaurant.categories.show', $category->id)->with('success', ($category->parent_id ? 'Subcategory' : 'Category') . ' created.');
    }

    public function update(Request $request, $id)
    {
        $restaurant = $this->currentRestaurant();
        abort_unless($restaurant, 404);

        $category = Category::where('restaurant_id', $restaurant->id)->findOrFail($id);
        $data = (new StoreCategoryForm())->data($request, $restaurant, $category);

        if (isset($data['image']) && $category->image) {
            MediaStorage::delete($category->image);
        }
        $category->update($data);

        return redirect()->route('restaurant.categories.show', $category->id)->with('success', 'Category saved.');
    }

    public function destroy($id)
    {
        $restaurant = $this->currentRestaurant();
        $category = Category::where('restaurant_id', $restaurant->id)->findOrFail($id);

        if ($category->children()->exists()) {
            return redirect()->back()->with('error', 'This category has subcategories. Delete or move them first.');
        }
        if ($category->menuItems()->count() > 0) {
            return redirect()->back()->with('error', 'This category still has ' . ($restaurant->service_type === 'food' ? 'menu items' : 'products') . '. Move or delete them first.');
        }

        if ($category->image) {
            MediaStorage::delete($category->image);
        }
        $category->delete();

        return redirect()->route('restaurant.categories.index')->with('success', 'Category deleted.');
    }

    public function reorder(Request $request)
    {
        $request->validate([
            'categories' => 'required|array',
            'categories.*.id' => 'required|exists:categories,id',
            'categories.*.order' => 'required|integer',
        ]);

        $restaurant = $this->currentRestaurant();
        foreach ($request->categories as $categoryData) {
            Category::where('restaurant_id', $restaurant?->id)->where('id', $categoryData['id'])->update(['display_order' => $categoryData['order']]);
        }

        return response()->json(['success' => true]);
    }

    private function formData(Restaurant $restaurant, Category $category): array
    {
        $serviceType = $restaurant->service_type ?: 'food';

        return [
            'restaurant' => $restaurant, 'category' => $category, 'serviceType' => $serviceType,
            'globalCategories' => (new CatalogProductForm())->globalCategoryOptions($serviceType),
            'cuisines' => $serviceType === 'food' ? Cuisine::active()->ordered()->get() : collect(),
            'mains' => Category::where('restaurant_id', $restaurant->id)->whereNull('parent_id')->where('id', '!=', $category->id ?? 0)->orderBy('display_order')->orderBy('name')->get(['id', 'name', 'global_category_id', 'global_subcategory_id', 'cuisine_id']),
            'hasChildren' => $category->exists && $category->children()->exists(),
        ];
    }
}
