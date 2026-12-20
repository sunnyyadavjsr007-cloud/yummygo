<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\RestaurantDeliverySetting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class DriverAssignmentService
{
    public function settingsFor(Restaurant $restaurant): RestaurantDeliverySetting
    {
        return RestaurantDeliverySetting::firstOrCreate(
            ['restaurant_id' => $restaurant->id],
            RestaurantDeliverySetting::defaultsFor($restaurant)
        );
    }

    public function autoAssignmentEnabled(Order $order): bool
    {
        $restaurant = $order->restaurant ?: Restaurant::find($order->restaurant_id);
        if (! $restaurant) {
            return false;
        }

        $settings = $this->settingsFor($restaurant);

        return (bool) $settings->auto_driver_assignment
            && $settings->assignment_strategy !== RestaurantDeliverySetting::STRATEGY_MANUAL;
    }

    public function maxAttemptsForOrder(Order $order): int
    {
        $restaurant = $order->restaurant ?: Restaurant::find($order->restaurant_id);
        if (! $restaurant) {
            return max(1, (int) AppSetting::getValue('max_driver_assignment_attempts', 30));
        }

        return max(1, (int) $this->settingsFor($restaurant)->max_retry_count);
    }

    public function responseTimeoutSeconds(Order $order): int
    {
        $restaurant = $order->restaurant ?: Restaurant::find($order->restaurant_id);
        if (! $restaurant) {
            return 120;
        }

        return max(20, (int) $this->settingsFor($restaurant)->driver_response_timeout_seconds);
    }

    public function findBestDriver(Order $order, array $excludeDriverIds = []): ?User
    {
        $restaurant = $order->restaurant ?: Restaurant::find($order->restaurant_id);
        if (! $restaurant) {
            return null;
        }

        $settings = $this->settingsFor($restaurant);
        if (! $settings->auto_driver_assignment || $settings->assignment_strategy === RestaurantDeliverySetting::STRATEGY_MANUAL) {
            return null;
        }

        foreach ($this->assignmentPools($settings) as $pool) {
            $driver = $this->rankedCandidates($order, $restaurant, $settings, $pool, $excludeDriverIds)->first();

            if ($driver) {
                $driver->setAttribute('assignment_pool', $pool);
                $driver->setAttribute('assignment_mode', $settings->normalizedMode());
                $driver->setAttribute('assignment_strategy', $settings->assignment_strategy);

                if ($settings->assignment_strategy === RestaurantDeliverySetting::STRATEGY_ROUND_ROBIN) {
                    Cache::put("restaurant_round_robin_driver_{$restaurant->id}", $driver->id, now()->addDays(30));
                }

                return $driver;
            }
        }

        return null;
    }

    public function eligibleManualDrivers(Order $order): Collection
    {
        $restaurant = $order->restaurant ?: Restaurant::find($order->restaurant_id);
        if (! $restaurant) {
            return collect();
        }

        $settings = $this->settingsFor($restaurant);

        return collect(['own', 'platform'])
            ->flatMap(fn (string $pool) => $this->rankedCandidates($order, $restaurant, $settings, $pool, []))
            ->unique('id')
            ->values();
    }

    protected function assignmentPools(RestaurantDeliverySetting $settings): array
    {
        return match ($settings->normalizedMode()) {
            RestaurantDeliverySetting::MODE_OWN => ['own'],
            RestaurantDeliverySetting::MODE_HYBRID => $settings->fallback_to_platform_driver
                ? ['own', 'platform']
                : ['own'],
            default => ['platform'],
        };
    }

    protected function rankedCandidates(
        Order $order,
        Restaurant $restaurant,
        RestaurantDeliverySetting $settings,
        string $pool,
        array $excludeDriverIds
    ): Collection {
        $query = User::role('delivery_partner')->where('is_active', true);

        if (! empty($excludeDriverIds)) {
            $query->whereNotIn('id', array_map('intval', $excludeDriverIds));
        }

        if ($pool === 'own' && Schema::hasColumn('users', 'owner_restaurant_id')) {
            $query->where('owner_restaurant_id', $restaurant->id);
        } elseif ($pool === 'platform' && Schema::hasColumn('users', 'driver_owner_type')) {
            $query->where(function ($builder) {
                $builder->whereNull('driver_owner_type')
                    ->orWhere('driver_owner_type', '')
                    ->orWhere('driver_owner_type', 'platform');
            });
        }

        if ($settings->preferred_vehicle_type && Schema::hasColumn('users', 'vehicle_type')) {
            $query->orderByRaw('CASE WHEN vehicle_type = ? THEN 0 ELSE 1 END', [$settings->preferred_vehicle_type]);
        }

        return $query->get()
            ->map(fn (User $driver) => $this->candidatePayload($driver, $order, $restaurant, $settings, $pool))
            ->filter()
            ->sortBy(fn (array $candidate) => $candidate['score'])
            ->map(fn (array $candidate) => tap($candidate['driver'], function (User $driver) use ($candidate, $pool, $settings) {
                $driver->setAttribute('assignment_pool', $pool);
                $driver->setAttribute('assignment_mode', $settings->normalizedMode());
                $driver->setAttribute('assignment_strategy', $settings->assignment_strategy);
                $driver->setAttribute('assignment_score', $candidate['score']);
                $driver->setAttribute('assignment_distance_km', $candidate['distance_km']);
            }))
            ->values();
    }

    protected function candidatePayload(
        User $driver,
        Order $order,
        Restaurant $restaurant,
        RestaurantDeliverySetting $settings,
        string $pool
    ): ?array {
        if (! $this->driverIsOnline($driver)) {
            return null;
        }

        if ($order->branch_id && $driver->branch_id && (int) $order->branch_id !== (int) $driver->branch_id) {
            if ($pool !== 'own' || ! $settings->allow_own_driver_outside_branch) {
                return null;
            }
        }

        if (! app(AutoAssignDriverService::class)->driverCanTakeOrder($driver, $order, $order->id)) {
            return null;
        }

        $activeOrders = app(AutoAssignDriverService::class)->activeOrderCountForDriver($driver, $order->id);
        $maxConcurrent = max(
            1,
            (int) ($driver->max_active_orders ?: $settings->max_concurrent_orders_per_driver)
        );

        if ($activeOrders >= $maxConcurrent) {
            return null;
        }

        $referenceLat = $restaurant->latitude ?? $order->delivery_lat;
        $referenceLng = $restaurant->longitude ?? $order->delivery_lng;
        $location = $this->driverLocation($driver);
        $distance = app(AutoAssignDriverService::class)->calculateDistance(
            $referenceLat,
            $referenceLng,
            $location['lat'] ?? null,
            $location['lng'] ?? null
        );

        $radius = max(0.5, (float) $settings->max_search_radius_km);
        if ($distance === PHP_FLOAT_MAX || $distance > $radius) {
            return null;
        }

        $driverRadius = (float) ($driver->driver_delivery_radius_km ?? 0);
        if ($driverRadius > 0 && $distance > $driverRadius) {
            return null;
        }

        $rating = $this->driverRating($driver);
        $idleMinutes = $this->idleMinutes($driver);
        $etaMinutes = max(1, (int) ceil(($distance / 22) * 60));
        $vehiclePenalty = $settings->preferred_vehicle_type
            && $driver->vehicle_type !== $settings->preferred_vehicle_type
                ? 20
                : 0;

        return [
            'driver' => $driver,
            'distance_km' => $distance,
            'score' => $this->score(
                $settings->assignment_strategy,
                $distance,
                $etaMinutes,
                $activeOrders,
                $rating,
                $idleMinutes,
                $vehiclePenalty,
                $driver->id,
                $restaurant->id
            ),
        ];
    }

    protected function driverIsOnline(User $driver): bool
    {
        $status = Cache::get("driver_status_{$driver->id}", []);

        if (($status['is_online'] ?? false) === true) {
            return true;
        }

        return in_array((string) ($driver->driver_status ?? ''), ['online', 'available'], true);
    }

    protected function driverLocation(User $driver): array
    {
        $cached = Cache::get("driver_location_{$driver->id}", []);

        return [
            'lat' => $cached['lat'] ?? $driver->latitude,
            'lng' => $cached['lng'] ?? $driver->longitude,
        ];
    }

    protected function score(
        ?string $strategy,
        float $distance,
        int $etaMinutes,
        int $activeOrders,
        float $rating,
        int $idleMinutes,
        int $vehiclePenalty,
        int $driverId,
        int $restaurantId
    ): float {
        return match ($strategy) {
            RestaurantDeliverySetting::STRATEGY_LEAST_BUSY => ($activeOrders * 100) + $distance + $vehiclePenalty,
            RestaurantDeliverySetting::STRATEGY_HIGHEST_RATING => ((5 - $rating) * 100) + $distance + $vehiclePenalty,
            RestaurantDeliverySetting::STRATEGY_SHORTEST_ETA => $etaMinutes + ($activeOrders * 20) + $vehiclePenalty,
            RestaurantDeliverySetting::STRATEGY_LONGEST_IDLE => max(0, 1000 - $idleMinutes) + $distance + $vehiclePenalty,
            RestaurantDeliverySetting::STRATEGY_ROUND_ROBIN => $this->roundRobinScore($driverId, $restaurantId) + $distance + $vehiclePenalty,
            default => ($distance * 10) + ($etaMinutes * 0.5) + ($activeOrders * 25) + ((5 - $rating) * 3) + $vehiclePenalty,
        };
    }

    protected function roundRobinScore(int $driverId, int $restaurantId): int
    {
        $lastDriverId = (int) Cache::get("restaurant_round_robin_driver_{$restaurantId}", 0);

        return $driverId > $lastDriverId ? $driverId - $lastDriverId : $driverId + 100000;
    }

    protected function driverRating(User $driver): float
    {
        $rating = Order::where('driver_id', $driver->id)
            ->where('status', 'delivered')
            ->whereNotNull('driver_rating')
            ->avg('driver_rating');

        return $rating !== null ? (float) $rating : 4.5;
    }

    protected function idleMinutes(User $driver): int
    {
        $lastDelivered = Order::where('driver_id', $driver->id)
            ->where('status', 'delivered')
            ->latest('delivered_at')
            ->value('delivered_at');

        return $lastDelivered ? now()->diffInMinutes($lastDelivered) : 1440;
    }
}
