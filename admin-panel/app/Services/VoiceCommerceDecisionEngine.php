<?php

namespace App\Services;

use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Str;

class VoiceCommerceDecisionEngine
{
    public function candidates(array $slots, User $user): array
    {
        $query = $this->autocorrect((string) ($slots['food_query'] ?? 'food'));
        $limit = 8;

        return MenuItem::query()
            ->with('restaurant')
            ->where('is_available', true)
            ->where(function ($statusQuery) {
                $statusQuery->whereNull('approval_status')->orWhere('approval_status', 'approved');
            })
            ->where(function ($itemQuery) use ($query) {
                $itemQuery->where('name', 'like', "%{$query}%")
                    ->orWhere('description', 'like', "%{$query}%")
                    ->orWhereJsonContains('tags', $query);
            })
            ->when(isset($slots['budget']), fn ($q) => $q->where(function ($priceQuery) use ($slots) {
                $priceQuery->where('discounted_price', '<=', $slots['budget'])
                    ->orWhere(function ($nested) use ($slots) {
                        $nested->whereNull('discounted_price')->where('price', '<=', $slots['budget']);
                    });
            }))
            ->when(isset($slots['restaurant_id']), fn ($q) => $q->where('restaurant_id', $slots['restaurant_id']))
            ->limit($limit * 2)
            ->get()
            ->filter(fn (MenuItem $item) => $item->is_scheduled_available && $item->restaurant)
            ->filter(fn (MenuItem $item) => $item->restaurant->isOpenNow())
            ->filter(fn (MenuItem $item) => ($slots['order_type'] ?? 'delivery') !== 'takeaway' || $item->restaurant->acceptsService('takeaway'))
            ->take($limit)
            ->values()
            ->map(fn (MenuItem $item) => $this->card($item, $user, $slots))
            ->all();
    }

    public function choose(array $candidates, array $slots, User $user): ?array
    {
        if ($candidates === []) {
            return null;
        }

        $strategy = $this->strategy($slots);
        $collection = collect($candidates);

        return match ($strategy) {
            'cheapest' => $collection->sortBy(fn ($card) => (float) ($card['price'] ?? PHP_INT_MAX))->first(),
            'fastest' => $collection->sortBy(fn ($card) => (int) ($card['preparation_time'] ?? 999))->first(),
            'highest_rated' => $collection->sortByDesc(fn ($card) => (float) data_get($card, 'restaurant.rating', 0))->first(),
            'favourite', 'previous_order' => $this->previousRestaurantCandidate($collection, $user) ?? $collection->first(),
            default => $collection->sortByDesc(fn ($card) => (float) data_get($card, 'restaurant.rating', 0))->first(),
        };
    }

    public function autocorrect(string $query): string
    {
        $normalized = Str::lower(trim($query));
        $map = [
            'panner' => 'paneer',
            'panir' => 'paneer',
            'burgar' => 'burger',
            'piza' => 'pizza',
            'pijja' => 'pizza',
        ];

        return $map[$normalized] ?? str_replace(array_keys($map), array_values($map), $normalized);
    }

    public function ambiguous(array $candidates, array $slots): bool
    {
        if (count($candidates) < 2) {
            return false;
        }

        $query = Str::lower((string) ($slots['food_query'] ?? ''));
        if ($query !== '' && $query !== 'food' && ! in_array($query, ['burger', 'pizza', 'biryani'], true)) {
            return false;
        }

        $names = collect($candidates)
            ->take(3)
            ->map(fn ($card) => Str::lower((string) ($card['name'] ?? '')))
            ->unique()
            ->values();

        return $names->count() > 1;
    }

    private function strategy(array $slots): string
    {
        $message = Str::lower((string) ($slots['raw_message'] ?? ''));
        if (str_contains($message, 'fastest') || str_contains($message, 'jaldi')) {
            return 'fastest';
        }
        if (str_contains($message, 'cheapest') || str_contains($message, 'sasta')) {
            return 'cheapest';
        }
        if (str_contains($message, 'favourite') || str_contains($message, 'favorite')) {
            return 'favourite';
        }

        return 'highest_rated';
    }

    private function previousRestaurantCandidate($collection, User $user): ?array
    {
        $restaurantId = Order::where('customer_id', $user->id)->latest()->value('restaurant_id');
        if (! $restaurantId) {
            return null;
        }

        return $collection->first(fn ($card) => (int) data_get($card, 'restaurant.id') === (int) $restaurantId);
    }

    private function card(MenuItem $item, User $user, array $slots): array
    {
        $restaurant = $item->restaurant;

        return [
            'id' => $item->id,
            'restaurant_id' => $item->restaurant_id,
            'name' => $item->name,
            'description' => $item->description,
            'price' => $item->final_price,
            'is_available' => (bool) ($item->is_available && $item->is_scheduled_available),
            'preparation_time' => (int) ($item->preparation_time ?? $restaurant?->order_lead_time ?? 20),
            'restaurant' => $restaurant ? [
                'id' => $restaurant->id,
                'name' => $restaurant->name,
                'rating' => (float) ($restaurant->rating ?? 0),
                'is_open' => $restaurant->isOpenNow(),
                'accepts_delivery' => $restaurant->acceptsService('delivery'),
                'accepts_takeaway' => $restaurant->acceptsService('takeaway'),
                'delivery_time' => (int) ($restaurant->delivery_time ?? 30),
                'preparation_time' => (int) ($restaurant->order_lead_time ?? 20),
            ] : null,
        ];
    }
}
