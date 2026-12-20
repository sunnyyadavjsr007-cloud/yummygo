<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaverPass extends Model
{
    protected $fillable = [
        'user_id',
        'home_section_id',
        'service_type',
        'price',
        'duration_days',
        'started_at',
        'expires_at',
        'activated_at',
        'status',
        'covered_items',
        'payment_method',
        'payment_reference',
        'gateway_order_id',
    ];

    protected $casts = [
        'price' => 'float',
        'duration_days' => 'integer',
        'started_at' => 'datetime',
        'expires_at' => 'datetime',
        'activated_at' => 'datetime',
        'covered_items' => 'array',
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_CANCELLED = 'cancelled';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isCurrentlyActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }

    /**
     * The locked pass price for a given master menu item id, or null when the
     * item is not covered by this pass.
     */
    public function passPriceFor(int $masterMenuItemId): ?float
    {
        if ($masterMenuItemId <= 0) {
            return null;
        }
        foreach ((array) $this->covered_items as $entry) {
            $id = (int) ($entry['master_menu_item_id'] ?? 0);
            if ($id === $masterMenuItemId && isset($entry['pass_price'])) {
                return (float) $entry['pass_price'];
            }
        }

        return null;
    }

    /**
     * The locked pass price for a restaurant menu item id (unmastered catalogue).
     */
    public function passPriceForItem(int $menuItemId): ?float
    {
        if ($menuItemId <= 0) {
            return null;
        }
        foreach ((array) $this->covered_items as $entry) {
            $id = (int) ($entry['menu_item_id'] ?? 0);
            if ($id === $menuItemId && isset($entry['pass_price'])) {
                return (float) $entry['pass_price'];
            }
        }

        return null;
    }

    public function scopeActiveFor(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId)
            ->where('status', self::STATUS_ACTIVE)
            ->where('expires_at', '>', now());
    }
}
