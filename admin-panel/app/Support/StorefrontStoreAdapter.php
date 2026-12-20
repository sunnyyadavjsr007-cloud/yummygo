<?php

namespace App\Support;

use App\Models\Restaurant;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Support\Collection;

class StorefrontStoreAdapter implements UrlRoutable
{
    public int $id;
    public ?string $slug;
    public string $name;
    public ?string $description;
    public ?string $address;
    public ?string $address_line_1;
    public ?string $city;
    public ?string $state;
    public string $service_type;
    public ?string $logo;
    public ?string $logo_image;
    public ?string $cover_image;
    public ?string $banner_image;
    public bool $is_open;
    public bool $is_featured;
    public float $rating;
    public int $reviews_count;
    public float $reviews_avg_rating;
    public ?float $delivery_radius_km;
    public ?float $minimum_order_amount;
    public array $meta;
    public Collection $products;

    public function __construct(public Restaurant $restaurant, ?Collection $products = null)
    {
        $this->id = (int) $restaurant->id;
        $this->slug = $restaurant->slug;
        $this->name = (string) $restaurant->name;
        $this->description = $restaurant->description;
        $this->address = $restaurant->address;
        $this->address_line_1 = $restaurant->address;
        $this->city = $restaurant->city;
        $this->state = $restaurant->state;
        $this->service_type = (string) ($restaurant->service_type ?: 'food');
        $this->logo = $restaurant->logo_image;
        $this->logo_image = $restaurant->logo_image;
        $this->cover_image = $restaurant->cover_image;
        $this->banner_image = $restaurant->banner_image;
        $this->is_open = (bool) $restaurant->is_open;
        $this->is_featured = (bool) $restaurant->is_featured;
        $this->rating = (float) ($restaurant->rating ?? 0);
        $this->reviews_count = (int) ($restaurant->reviews_count ?? $restaurant->total_ratings ?? 0);
        $this->reviews_avg_rating = (float) ($restaurant->reviews_avg_rating ?? $restaurant->rating ?? 0);
        $this->delivery_radius_km = $restaurant->delivery_radius !== null ? (float) $restaurant->delivery_radius : null;
        $this->minimum_order_amount = $restaurant->min_order_amount !== null ? (float) $restaurant->min_order_amount : null;
        $this->meta = [
            'eta_label' => $restaurant->delivery_time ?: ($this->service_type === 'food' ? '30-40 mins' : '10-15 mins'),
            'delivery_time_label' => $restaurant->delivery_time,
            'delivery_fee' => $restaurant->delivery_fee,
            'cuisines' => $restaurant->cuisine_names ?? [],
        ];
        $this->products = $products ?? collect();
    }

    public function getRouteKey(): mixed
    {
        return $this->slug ?: $this->id;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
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
        return $this->restaurant->{$key};
    }

    public function __isset(string $key): bool
    {
        return property_exists($this, $key) || isset($this->restaurant->{$key});
    }
}
