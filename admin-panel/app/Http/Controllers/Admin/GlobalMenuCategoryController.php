<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cuisine;
use App\Models\GlobalMenuCategory;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GlobalMenuCategoryController extends Controller
{
    public function index(Request $request)
    {
        $services = $this->serviceOptions();
        $selectedService = $request->string('service_type')->toString();
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $categories = GlobalMenuCategory::with(['children' => fn ($c) => $c->when($status === 'active', fn ($x) => $x->where('is_active', true))->when($status === 'off', fn ($x) => $x->where('is_active', false))])
            ->parents()
            ->when($selectedService !== '', fn ($query) => $query->where('service_type', $selectedService))
            ->when($status === 'active', fn ($w) => $w->where('is_active', true))
            ->when($status === 'off', fn ($w) => $w->where('is_active', false))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhereHas('children', fn ($c) => $c->where('name', 'like', "%{$q}%"))))
            ->orderBy('display_order')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $counts = $this->productCounts($categories->getCollection()->flatMap(fn ($c) => $c->children->pluck('id')->push($c->id))->all());
        $totals = [
            'main' => GlobalMenuCategory::parents()->when($selectedService !== '', fn ($w) => $w->where('service_type', $selectedService))->count(),
            'sub' => GlobalMenuCategory::whereNotNull('parent_id')->when($selectedService !== '', fn ($w) => $w->where('service_type', $selectedService))->count(),
            'off' => GlobalMenuCategory::where('is_active', false)->when($selectedService !== '', fn ($w) => $w->where('service_type', $selectedService))->count(),
        ];
        $perService = GlobalMenuCategory::query()->selectRaw('service_type, count(*) as n')->groupBy('service_type')->pluck('n', 'service_type');

        return view('admin.global-menu-categories.index', compact('categories', 'services', 'selectedService', 'counts', 'q', 'status', 'totals', 'perService'));
    }

    public function show(GlobalMenuCategory $globalMenuCategory)
    {
        $globalMenuCategory->load(['parent', 'children', 'cuisine']);
        $ids = $globalMenuCategory->children->pluck('id')->push($globalMenuCategory->id)->all();
        $counts = $this->productCounts($ids);
        $products = \App\Models\MenuItem::query()
            ->whereHas('category', fn ($c) => $c->whereIn('global_category_id', $ids)->orWhereIn('global_subcategory_id', $ids))
            ->with('restaurant:id,name')->latest()->limit(10)->get();
        $set = $globalMenuCategory->default_attribute_set_id ? \App\Models\AttributeSet::find($globalMenuCategory->default_attribute_set_id) : null;

        return view('admin.global-menu-categories.show', [
            'category' => $globalMenuCategory,
            'service' => $this->serviceOptions()->firstWhere('slug', $globalMenuCategory->service_type),
            'counts' => $counts,
            'products' => $products,
            'attributeSet' => $set,
        ]);
    }

    /** @param int[] $ids @return array<int,int> category id => number of products filed under it (or its subcategories) */
    private function productCounts(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $out = array_fill_keys($ids, 0);
        $rows = DB::table('menu_items')->join('categories', 'categories.id', '=', 'menu_items.category_id')
            ->where(fn ($w) => $w->whereIn('categories.global_category_id', $ids)->orWhereIn('categories.global_subcategory_id', $ids))
            ->selectRaw('categories.global_category_id as g, categories.global_subcategory_id as sg, count(*) as n')
            ->groupBy('categories.global_category_id', 'categories.global_subcategory_id')->get();
        foreach ($rows as $r) {
            foreach ([(int) $r->g, (int) $r->sg] as $id) {
                if ($id && isset($out[$id])) {
                    $out[$id] += (int) $r->n;
                }
            }
        }

        return $out;
    }

    public function create()
    {
        $parent = null;

        if (request()->filled('parent_id')) {
            $parent = GlobalMenuCategory::parents()->find(request()->integer('parent_id'));
        }

        $services = $this->serviceOptions();
        $defaultService = $services->first()?->slug ?? 'grocery';

        return view('admin.global-menu-categories.create', [
            'category' => new GlobalMenuCategory([
                'service_type' => $parent?->service_type ?? request()->string('service_type', $defaultService)->toString(),
                'parent_id' => $parent?->id,
            ]),
            'parents' => $this->parentOptions(),
            'services' => $services,
            'cuisines' => Cuisine::query()->where('is_active', true)->orderBy('display_order')->orderBy('name')->get(),
            'attributeSets' => \App\Models\AttributeSet::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        GlobalMenuCategory::create($this->validatedData($request));

        return redirect()->route('admin.global-menu-categories.index', ['service_type' => $request->input('service_type')])
            ->with('success', 'Global category created successfully.');
    }

    public function edit(GlobalMenuCategory $globalMenuCategory)
    {
        $globalMenuCategory->loadMissing('children');

        return view('admin.global-menu-categories.edit', [
            'category' => $globalMenuCategory,
            'parents' => $this->parentOptions($globalMenuCategory->id),
            'services' => $this->serviceOptions(),
            'cuisines' => Cuisine::query()->where('is_active', true)->orderBy('display_order')->orderBy('name')->get(),
            'attributeSets' => \App\Models\AttributeSet::where('is_active', true)->orderBy('name')->get(),
            'hasProducts' => array_sum($this->productCounts($globalMenuCategory->children->pluck('id')->push($globalMenuCategory->id)->all())) > 0,
        ]);
    }

    public function update(Request $request, GlobalMenuCategory $globalMenuCategory)
    {
        $globalMenuCategory->update($this->validatedData($request, $globalMenuCategory));

        return redirect()->route('admin.global-menu-categories.index', ['service_type' => $request->input('service_type')])
            ->with('success', 'Global category updated successfully.');
    }

    public function destroy(GlobalMenuCategory $globalMenuCategory)
    {
        $serviceType = $globalMenuCategory->service_type;
        DB::transaction(function () use ($globalMenuCategory) {
            $children = $globalMenuCategory->children()->get();
            foreach ($children as $child) {
                DB::table('master_menu_items')->where('global_category_id', $globalMenuCategory->id)
                    ->where('global_subcategory_id', $child->id)
                    ->update(['global_category_id' => $child->id, 'global_subcategory_id' => null, 'category_name' => $child->name, 'subcategory_name' => null]);
                DB::table('categories')->where('global_category_id', $globalMenuCategory->id)
                    ->where('global_subcategory_id', $child->id)
                    ->update(['global_category_id' => $child->id, 'global_subcategory_id' => null, 'name' => $child->name]);
            }

            if ($globalMenuCategory->parent_id) {
                DB::table('master_menu_items')->where('global_subcategory_id', $globalMenuCategory->id)
                    ->update(['global_category_id' => $globalMenuCategory->parent_id, 'global_subcategory_id' => null, 'category_name' => $globalMenuCategory->parent?->name, 'subcategory_name' => null]);
                DB::table('categories')->where('global_subcategory_id', $globalMenuCategory->id)
                    ->update(['global_category_id' => $globalMenuCategory->parent_id, 'global_subcategory_id' => null, 'name' => $globalMenuCategory->parent?->name]);
            } else {
                DB::table('master_menu_items')->where('global_category_id', $globalMenuCategory->id)
                    ->update(['global_category_id' => null, 'global_subcategory_id' => null, 'category_name' => null, 'subcategory_name' => null]);
                DB::table('categories')->where('global_category_id', $globalMenuCategory->id)
                    ->update(['global_category_id' => null, 'global_subcategory_id' => null]);
            }

            // Keep existing subcategory assignments valid if an administrator removes a parent.
            if ($children->isNotEmpty()) {
                $globalMenuCategory->children()->update(['parent_id' => null]);
            }
            $this->deleteCategoryImage($globalMenuCategory);
            $this->deleteCategoryCardBackgroundImage($globalMenuCategory);
            $globalMenuCategory->delete();
        });

        return redirect()->route('admin.global-menu-categories.index', ['service_type' => $serviceType])
            ->with('success', 'Global category deleted successfully.');
    }

    private function validatedData(Request $request, ?GlobalMenuCategory $category = null): array
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', Rule::exists('global_menu_categories', 'id')->whereNull('parent_id')],
            'cuisine_id' => ['nullable', Rule::exists('cuisines', 'id')],
            'service_type' => ['required', 'string', Rule::in(\App\Models\Service::CATEGORY_ENABLED_SLUGS)],
            'name' => 'required|string|max:120',
            'description' => 'nullable|string',
            'tax_rate' => 'nullable|required_if:service_type,grocery|numeric|min:0|max:100',
            'commission_rate' => 'nullable|required_if:service_type,grocery|numeric|min:0|max:100',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'card_background_color' => 'nullable|string|max:24',
            'card_text_color' => 'nullable|string|max:24',
            'card_background_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'remove_card_background_image' => 'nullable|boolean',
            'display_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
            'is_featured' => 'nullable|boolean',
            'icon' => 'nullable|image|mimes:jpeg,png,jpg,webp,svg|max:1024',
            'banner' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:3072',
            'seo_title' => 'nullable|string|max:190',
            'seo_description' => 'nullable|string|max:400',
            'default_attribute_set_id' => 'nullable|integer|exists:attribute_sets,id',
            'header_bg_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'header_font_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'search_hints_text' => 'nullable|string|max:1000',
            'remove_icon' => 'nullable|boolean',
            'remove_banner' => 'nullable|boolean',
        ]);

        if (($validated['parent_id'] ?? null) && $category && (int) $validated['parent_id'] === (int) $category->id) {
            abort(422, 'A category cannot be its own parent.');
        }

        if ($category && $category->children()->exists()) {
            abort_unless(empty($validated['parent_id']), 422, 'A parent category cannot be moved under another category while it has subcategories.');
            abort_unless($validated['service_type'] === $category->service_type, 422, 'Move or remove its subcategories before changing the service.');
        }

        if ($validated['parent_id'] ?? null) {
            $parent = GlobalMenuCategory::findOrFail($validated['parent_id']);
            abort_unless($parent->parent_id === null, 422, 'Subcategories can only be attached to a parent category.');
            abort_unless($parent->service_type === $validated['service_type'], 422, 'Parent category must use the same service.');
        }

        if ($validated['service_type'] !== 'grocery') {
            $validated['tax_rate'] = null;
            $validated['commission_rate'] = null;
        }
        if ($validated['service_type'] !== 'food') {
            $validated['cuisine_id'] = null;
        }

        $validated['slug'] = Str::slug($validated['name']);
        $validated['display_order'] = $validated['display_order'] ?? 0;
        $validated['is_active'] = $request->has('is_active');

        unset($validated['image'], $validated['icon'], $validated['banner'], $validated['search_hints_text'], $validated['remove_icon'], $validated['remove_banner']);
        $validated['is_featured'] = $request->boolean('is_featured');
        $validated['search_hints'] = array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', (string) $request->input('search_hints_text', '')))));
        foreach (['icon' => 'global-categories/icons', 'banner' => 'global-categories/banners'] as $field => $dir) {
            if ($request->hasFile($field)) {
                if ($category?->{$field} && ! Str::startsWith($category->{$field}, ['http://', 'https://', 'data:'])) {
                    Storage::disk('public')->delete($category->{$field});
                }
                $validated[$field] = $request->file($field)->store($dir, 'public');
            } elseif ($request->boolean('remove_' . $field) && $category) {
                if ($category->{$field} && ! Str::startsWith($category->{$field}, ['http://', 'https://', 'data:'])) {
                    Storage::disk('public')->delete($category->{$field});
                }
                $validated[$field] = null;
            }
        }

        if ($request->hasFile('image')) {
            if ($category) {
                $this->deleteCategoryImage($category);
            }

            $validated['image'] = $request->file('image')->store('global-categories', 'public');
        }

        if ($request->boolean('remove_card_background_image') && $category) {
            $this->deleteCategoryCardBackgroundImage($category);
            $validated['card_background_image'] = null;
        }

        if ($request->hasFile('card_background_image')) {
            if ($category) {
                $this->deleteCategoryCardBackgroundImage($category);
            }

            $validated['card_background_image'] = $request->file('card_background_image')->store('global-categories/backgrounds', 'public');
        }

        return $validated;
    }

    private function deleteCategoryImage(GlobalMenuCategory $category): void
    {
        if (! $category->image || Str::startsWith($category->image, ['http://', 'https://', 'data:'])) {
            return;
        }

        Storage::disk('public')->delete($category->image);
    }

    private function deleteCategoryCardBackgroundImage(GlobalMenuCategory $category): void
    {
        if (! $category->card_background_image || Str::startsWith($category->card_background_image, ['http://', 'https://', 'data:'])) {
            return;
        }

        Storage::disk('public')->delete($category->card_background_image);
    }

    private function parentOptions(?int $exceptId = null)
    {
        return GlobalMenuCategory::parents()
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))
            ->orderBy('display_order')
            ->orderBy('name')
            ->get();
    }

    private function serviceOptions()
    {
        return Service::query()
            ->whereIn('slug', Service::CATEGORY_ENABLED_SLUGS)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'header_color', 'header_visible', 'is_active']);
    }
}
