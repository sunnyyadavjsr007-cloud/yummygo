<?php

namespace App\Http\Resources;

use App\Services\MediaStorage;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class MenuItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $images = collect($this->images ?? [])
            ->map(fn ($img) => MediaStorage::url((string) $img))
            ->filter()
            ->values()
            ->all();

        return [
            'id' => $this->id,
            'restaurant_id' => $this->restaurant_id,
            'master_menu_item_id' => $this->master_menu_item_id,
            'item_source' => $this->item_source ?? 'custom',
            'category_id' => $this->category_id,
            'category_name' => $this->category_name ?? $this->category?->name,
            'global_category_id' => $this->category?->global_category_id ?? $this->masterMenuItem?->global_category_id,
            'global_subcategory_id' => $this->category?->global_subcategory_id ?? $this->masterMenuItem?->global_subcategory_id,
            'global_category_name' => $this->masterMenuItem?->category_name,
            'subcategory_name' => $this->masterMenuItem?->subcategory_name,
            'cuisine_id' => $this->cuisine_id,
            'cuisine_name' => $this->cuisine_name ?? $this->cuisine?->name,
            'brand_id' => $this->brand_id,
            'brand_name' => $this->brand_name ?? $this->brand?->name,
            'brand_image' => $this->brand?->image_url,
            'brand' => $this->brand ? [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
                'image' => $this->brand->image_url,
                'image_url' => $this->brand->image_url,
            ] : null,
            'name' => $this->name,
            'sku' => $this->sku,
            'description' => $this->description,
            'price' => $this->price,
            'discounted_price' => $this->discounted_price,
            'final_price' => $this->getFinalPriceAttribute(),
            'images' => $images,
            'image' => $images[0] ?? null,
            'image_url' => $images[0] ?? null,
            'is_veg' => $this->is_veg,
            'is_rx_required' => (bool) $this->is_rx_required,
            'food_type' => $this->food_type ?: ($this->is_veg ? 'veg' : 'non_veg'),
            'diet_label' => $this->diet_label,
            'is_available' => $this->is_orderable_now,
            'is_enabled' => (bool) $this->is_available,
            'is_scheduled_available' => $this->is_scheduled_available,
            'restaurant_is_open_now' => (bool) $this->restaurant?->isOpenNow(),
            'is_orderable_now' => $this->is_orderable_now,
            'track_inventory' => (bool) $this->track_inventory,
            'stock_quantity' => $this->track_inventory ? (int) ($this->stock_quantity ?? 0) : null,
            'in_stock' => $this->hasInventoryAvailable(),
            'replacement_available' => (bool) $this->replacement_available,
            'replacement_policy' => $this->replacement_available ? $this->replacement_policy : null,
            'custom_fields' => $this->custom_fields ?? [],
            'color_variants' => collect($this->color_variants ?? [])
                ->map(function ($variant) {
                    if (! is_array($variant)) {
                        return null;
                    }

                    return [
                        'name' => $variant['name'] ?? '',
                        'hex' => $variant['hex'] ?? null,
                        'image' => isset($variant['image']) ? MediaStorage::url((string) $variant['image']) : null,
                        'image_url' => isset($variant['image']) ? MediaStorage::url((string) $variant['image']) : null,
                        'price_mode' => $variant['price_mode'] ?? 'same',
                        'price' => isset($variant['price']) ? (float) $variant['price'] : null,
                        'is_available' => (bool) ($variant['is_available'] ?? true),
                    ];
                })
                ->filter()
                ->values()
                ->all(),
            'is_favorite' => $request->user()
                ? $request->user()->favoriteMenuItems()->whereKey($this->id)->exists()
                : false,
            'availability_status' => $this->is_orderable_now
                ? 'available'
                : (! $this->restaurant?->isOpenNow()
                    ? 'restaurant_closed'
                    : ($this->track_inventory && ! $this->hasInventoryAvailable() ? 'out_of_stock' : 'item_unavailable')),
            'availability_schedule' => $this->availability_schedule ?? [],
            'approval_status' => $this->approval_status ?? 'approved',
            'is_recommended' => $this->is_recommended,
            'is_bestseller' => (bool) $this->is_bestseller,
            'is_new' => (bool) $this->is_new,
            'is_spicy' => (bool) $this->is_spicy,
            'is_combo' => (bool) $this->is_combo,
            'variants' => $this->variants ?? [],
            'add_ons' => $this->add_ons ?? [],
            'preparation_time' => $this->preparation_time,
            'rating' => $this->rating,
            'total_orders' => $this->total_orders,
            'tags' => $this->tags,
        ];
    }
}
