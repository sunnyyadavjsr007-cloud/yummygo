<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantDeliverySetting extends Model
{
    public const MODE_PLATFORM = 'platform';
    public const MODE_OWN = 'own';
    public const MODE_HYBRID = 'hybrid';

    public const STRATEGY_NEAREST = 'nearest';
    public const STRATEGY_LEAST_BUSY = 'least_busy';
    public const STRATEGY_ROUND_ROBIN = 'round_robin';
    public const STRATEGY_HIGHEST_RATING = 'highest_rating';
    public const STRATEGY_SHORTEST_ETA = 'shortest_eta';
    public const STRATEGY_LONGEST_IDLE = 'longest_idle';
    public const STRATEGY_MANUAL = 'manual';

    protected $fillable = [
        'restaurant_id',
        'delivery_mode',
        'auto_driver_assignment',
        'assignment_strategy',
        'max_search_radius_km',
        'driver_response_timeout_seconds',
        'max_retry_count',
        'fallback_to_platform_driver',
        'allow_driver_reassignment',
        'allow_manual_override',
        'allow_own_driver_outside_branch',
        'max_concurrent_orders_per_driver',
        'preferred_vehicle_type',
        'business_rules',
    ];

    protected $casts = [
        'auto_driver_assignment' => 'boolean',
        'fallback_to_platform_driver' => 'boolean',
        'allow_driver_reassignment' => 'boolean',
        'allow_manual_override' => 'boolean',
        'allow_own_driver_outside_branch' => 'boolean',
        'business_rules' => 'array',
        'max_search_radius_km' => 'decimal:2',
        'max_concurrent_orders_per_driver' => 'integer',
        'driver_response_timeout_seconds' => 'integer',
        'max_retry_count' => 'integer',
    ];

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public static function defaultsFor(Restaurant $restaurant): array
    {
        return [
            'restaurant_id' => $restaurant->id,
            'delivery_mode' => self::MODE_PLATFORM,
            'auto_driver_assignment' => true,
            'assignment_strategy' => self::STRATEGY_NEAREST,
            'max_search_radius_km' => (float) ($restaurant->delivery_radius ?? 10),
            'driver_response_timeout_seconds' => 120,
            'max_retry_count' => 30,
            'fallback_to_platform_driver' => true,
            'allow_driver_reassignment' => true,
            'allow_manual_override' => true,
            'allow_own_driver_outside_branch' => false,
            'max_concurrent_orders_per_driver' => 1,
            'preferred_vehicle_type' => null,
            'business_rules' => [],
        ];
    }

    public function normalizedMode(): string
    {
        return in_array($this->delivery_mode, [self::MODE_PLATFORM, self::MODE_OWN, self::MODE_HYBRID], true)
            ? $this->delivery_mode
            : self::MODE_PLATFORM;
    }
}
