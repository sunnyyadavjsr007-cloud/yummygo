<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Cuisine;
use App\Models\GlobalMenuCategory;
use App\Models\Restaurant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What a store's own category must be, whichever way it is made (store panel or store app):
 * filed under an admin category (and optionally subcategory), a main category or a subcategory of one of the store's own,
 * and, for a restaurant, mapped to a cuisine.
 */
class StoreCategoryForm
{
    /** @return array<string,mixed> columns to save */
    public function data(Request $request, Restaurant $store, ?Category $category): array
    {
        $service = $store->service_type ?: 'food';
        $isFood = $service === 'food';

        $v = $request->validate([
            'global_category_id' => ['required', 'integer', 'exists:global_menu_categories,id'],
            'global_subcategory_id' => ['nullable', 'integer', 'exists:global_menu_categories,id'],
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('restaurant_id', $store->id)],
            'cuisine_id' => [$isFood ? 'required' : 'nullable', 'integer', Rule::exists('cuisines', 'id')],
            'name' => ['required', 'string', 'max:255'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ], [
            'global_category_id.required' => 'Choose the admin category this belongs to.',
            'cuisine_id.required' => 'Choose the cuisine this category serves.',
            'name.required' => 'Give your category a name.',
        ]);

        $parentGlobal = GlobalMenuCategory::active()->where('service_type', $service)->whereNull('parent_id')->find($v['global_category_id']);
        if (! $parentGlobal) {
            throw ValidationException::withMessages(['global_category_id' => 'Pick a category from your service.']);
        }
        $pricing = $parentGlobal;
        $sub = null;
        if (! empty($v['global_subcategory_id'])) {
            $sub = GlobalMenuCategory::active()->where('service_type', $service)->where('parent_id', $parentGlobal->id)->find($v['global_subcategory_id']);
            if (! $sub) {
                throw ValidationException::withMessages(['global_subcategory_id' => 'That subcategory is not under the chosen category.']);
            }
            $pricing = $sub;
        }

        $parent = null;
        if (! empty($v['parent_id'])) {
            $parent = Category::where('restaurant_id', $store->id)->find($v['parent_id']);
            if ($parent->parent_id) {
                throw ValidationException::withMessages(['parent_id' => 'A subcategory cannot have its own subcategories. Pick a main category.']);
            }
            if ($category?->exists && ($parent->id === $category->id || $category->children()->exists())) {
                throw ValidationException::withMessages(['parent_id' => 'This category has subcategories of its own, so it cannot sit under another one.']);
            }
            if ((int) $parent->global_category_id !== (int) $parentGlobal->id) {
                throw ValidationException::withMessages(['global_category_id' => 'A subcategory stays under the same admin category as its parent (' . ($parent->globalCategory?->name ?? 'unmapped') . ').']);
            }
        }

        $taken = Category::where('restaurant_id', $store->id)
            ->where('parent_id', $parent?->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($v['name']))])
            ->when($category?->exists, fn ($q) => $q->where('id', '!=', $category->id))
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => 'You already have a ' . ($parent ? 'subcategory' : 'category') . ' with this name' . ($parent ? ' under ' . $parent->name : '') . '.']);
        }

        $data = [
            'parent_id' => $parent?->id,
            'global_category_id' => $parentGlobal->id,
            'global_subcategory_id' => $sub?->id,
            'cuisine_id' => $isFood ? (int) $v['cuisine_id'] : null,
            'name' => trim($v['name']),
            'display_order' => (int) ($v['display_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
            'tax_rate' => $pricing->tax_rate,
            'commission_rate' => $pricing->commission_rate,
        ];
        if ($request->hasFile('image')) {
            $data['image'] = MediaStorage::store($request->file('image'), 'categories');
        }

        return $data;
    }

    /** Main categories first, each followed by its subcategories, ready for a list or a dropdown. */
    public function tree(int $restaurantId)
    {
        $all = Category::where('restaurant_id', $restaurantId)->with('globalCategory', 'globalSubcategory')->orderBy('display_order')->orderBy('name')->get();
        $out = collect();
        foreach ($all->whereNull('parent_id') as $main) {
            $out->push($main);
            foreach ($all->where('parent_id', $main->id) as $child) {
                $child->setRelation('parent', $main);
                $out->push($child);
            }
        }
        // orphans (parent removed) still show
        foreach ($all->whereNotNull('parent_id')->whereNotIn('parent_id', $all->pluck('id')) as $orphan) {
            $out->push($orphan);
        }

        return $out;
    }
}
