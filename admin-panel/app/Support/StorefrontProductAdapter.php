<?php

namespace App\Support;

use App\Models\MenuItem;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Support\Collection;

class StorefrontProductAdapter implements UrlRoutable
{
    public int $id;
    public string $name;
    public ?string $description;
    public ?string $short_description;
    public ?string $sku;
    public array $images;
    public ?string $image;
    public float $base_price;
    public ?float $compare_price;
    public Collection $variants;
    public mixed $category;
    public mixed $brand;
    public ?StorefrontStoreAdapter $store;
    public Collection $reviews;
    public int $reviews_count;
    public float $reviews_avg_rating;
    public ?int $preparation_time_minutes;
    public bool $track_inventory;
    public ?int $available_quantity;
    public ?int $stock_quantity;
    public bool $is_active;
    public array $attributes;
    public array $ingredients_translations;
    public array $tags_translations;

    public function __construct(public MenuItem $item, ?StorefrontStoreAdapter $store = null)
    {
        $this->id = (int) $item->id;
        $this->name = (string) $item->name;
        $this->description = $item->description;
        $this->short_description = $item->description ? str($item->description)->limit(90)->toString() : null;
        $this->sku = $item->sku;
        $this->images = collect($item->images ?? [])->filter()->values()->all();
        $this->image = $item->image;
        $this->base_price = (float) ($item->final_price ?? $item->price ?? 0);
        $this->compare_price = $item->discounted_price !== null && (float) $item->discounted_price < (float) $item->price
            ? (float) $item->price
            : null;
        $this->variants = $this->normalizeVariants($item);
        $this->category = $item->category;
        $this->brand = $item->brand;
        $this->store = $store ?? ($item->restaurant ? new StorefrontStoreAdapter($item->restaurant) : null);
        $this->reviews = collect();
        $this->reviews_count = 0;
        $this->reviews_avg_rating = (float) ($item->rating ?? 0);
        $this->preparation_time_minutes = $item->preparation_time !== null ? (int) $item->preparation_time : null;
        $this->track_inventory = (bool) $item->track_inventory;
        $this->available_quantity = $item->stock_quantity !== null ? (int) $item->stock_quantity : null;
        $this->stock_quantity = $this->available_quantity;
        $this->is_active = (bool) $item->is_available && (! $item->approval_status || $item->approval_status === 'approved');
        $this->attributes = is_array($item->custom_fields) ? $item->custom_fields : [];
        $this->ingredients_translations = [];
        $this->tags_translations = is_array($item->tags) ? ['en' => $item->tags] : [];
    }

    public function getRouteKey(): mixed
    {
        return $this->id;
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    public function resolveRouteBinding($value, $field = null): mixed
    {
        return null;
    }

    public function resolveChildRouteBinding($childType, $value, $field): mixed
    {
        return null;
    }

    public function __get(string $key): mixed
    {
        return $this->item->{$key};
    }

    public function __isset(string $key): bool
    {
        return property_exists($this, $key) || isset($this->item->{$key});
    }

    private function normalizeVariants(MenuItem $item): Collection
    {
        $variants = collect($item->variants ?? [])
            ->map(function ($variant, int $index) use ($item) {
                $price = (float) data_get($variant, 'price', $item->final_price ?? $item->price ?? 0);
                $compare = data_get($variant, 'compare_price');
                if ($compare === null && $item->discounted_price !== null && (float) $item->discounted_price < (float) $item->price) {
                    $compare = (float) $item->price;
                    $price = (float) $item->discounted_price;
                }

                return (object) [
                    'id' => data_get($variant, 'id', $index + 1),
                    'name' => data_get($variant, 'name') ?: data_get($variant, 'label') ?: 'Default',
                    'price' => $price,
                    'compare_price' => $compare !== null ? (float) $compare : null,
                    'is_default' => (bool) data_get($variant, 'is_default', $index === 0),
                    'stock_quantity' => data_get($variant, 'stock_quantity', $item->stock_quantity),
                    'sku' => data_get($variant, 'sku', $item->sku),
                    'weight' => data_get($variant, 'weight', ''),
                    'color' => data_get($variant, 'color', ''),
                    'color_hex' => data_get($variant, 'color_hex', ''),
                    'size' => data_get($variant, 'size', ''),
                    'images' => data_get($variant, 'images', []),
                    'custom_attributes' => data_get($variant, 'custom_attributes', []),
                ];
            })
            ->values();

        if ($variants->isEmpty()) {
            $variants->push((object) [
                'id' => null,
                'name' => 'Regular',
                'price' => (float) ($item->final_price ?? $item->price ?? 0),
                'compare_price' => $item->discounted_price !== null && (float) $item->discounted_price < (float) $item->price ? (float) $item->price : null,
                'is_default' => true,
                'stock_quantity' => $item->stock_quantity,
                'sku' => $item->sku,
                'weight' => '',
                'color' => '',
                'color_hex' => '',
                'size' => '',
                'images' => [],
                'custom_attributes' => [],
            ]);
        }

        return $variants;
    }
}