<?php

namespace App\Models;

use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuItem extends Model
{
    use \App\Models\Concerns\RecordsSyncChanges;

    public const SYNC_ENTITY = 'products';

    protected $fillable = [
        'restaurant_id', 'master_menu_item_id', 'item_source', 'category_id', 'cuisine_id', 'brand_id', 'name', 'sku', 'description', 'price',
        'discounted_price', 'images', 'is_veg', 'food_type', 'is_available', 'track_inventory', 'stock_quantity', 'replacement_available', 'replacement_policy', 'custom_fields', 'color_variants', 'is_recommended',
        'is_bestseller', 'is_new', 'is_spicy', 'is_combo', 'availability_schedule', 'approval_status',
        'preparation_time', 'rating', 'total_orders', 'tags', 'variants', 'add_ons', 'is_rx_required',
        'slug', 'barcode', 'unit', 'seo_title', 'seo_description', 'attribute_set_id'
    ];
    
    protected $casts = [
        'images' => 'array',
        'tags' => 'array',
        'variants' => 'array',
        'add_ons' => 'array',
        'availability_schedule' => 'array',
        'is_veg' => 'boolean',
        'is_available' => 'boolean',
        'track_inventory' => 'boolean',
        'stock_quantity' => 'integer',
        'replacement_available' => 'boolean',
        'custom_fields' => 'array',
        'color_variants' => 'array',
        'is_recommended' => 'boolean',
        'is_bestseller' => 'boolean',
        'is_new' => 'boolean',
        'is_spicy' => 'boolean',
        'is_combo' => 'boolean',
        'price' => 'decimal:5',
        'discounted_price' => 'decimal:5',
    ];

    protected $appends = [
        'diet_label',
        'image',
        'image_url',
        'is_orderable_now',
    ];
    
    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
    
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function cuisine(): BelongsTo
    {
        return $this->belongsTo(Cuisine::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function masterMenuItem(): BelongsTo
    {
        return $this->belongsTo(MasterMenuItem::class);
    }
    
    public function getFinalPriceAttribute(): float
    {
        return (float) ($this->discounted_price ?? $this->price);
    }

    public function getDietLabelAttribute(): string
    {
        return match ($this->food_type ?: ($this->is_veg ? 'veg' : 'non_veg')) {
            'egg' => 'Egg',
            'non_veg' => 'Non-Veg',
            default => 'Veg',
        };
    }

    public function getImageAttribute()
    {
        return is_array($this->images) && count($this->images) ? $this->images[0] : null;
    }

    public function getImageUrlAttribute(): ?string
    {
        return MediaStorage::url($this->image);
    }

    public function getIsScheduledAvailableAttribute(): bool
    {
        if (!$this->is_available || !$this->hasInventoryAvailable() || ($this->approval_status && $this->approval_status !== 'approved')) {
            return false;
        }

        $schedule = $this->availability_schedule;
        if (!is_array($schedule) || empty($schedule)) {
            return true;
        }

        $timezone = $this->restaurant?->timezone ?: config('app.timezone', 'Asia/Kolkata');
        $now = now($timezone);
        $currentMinutes = ((int) $now->format('H')) * 60 + (int) $now->format('i');
        $today = strtolower($now->format('l'));

        foreach ($schedule as $slot) {
            if (!is_array($slot) || empty($slot['start']) || empty($slot['end'])) {
                continue;
            }

            $days = $slot['days'] ?? [];
            if (is_array($days) && count($days) && !in_array($today, array_map('strtolower', $days), true)) {
                continue;
            }

            $start = $this->timeToMinutes((string) $slot['start']);
            $end = $this->timeToMinutes((string) $slot['end']);
            if ($start === null || $end === null) {
                continue;
            }

            if ($start <= $end && $currentMinutes >= $start && $currentMinutes <= $end) {
                return true;
            }

            if ($start > $end && ($currentMinutes >= $start || $currentMinutes <= $end)) {
                return true;
            }
        }

        return false;
    }

    public function getIsOrderableNowAttribute(): bool
    {
        return $this->is_scheduled_available && (bool) $this->restaurant?->isOpenNow();
    }

    public function hasInventoryAvailable(int $quantity = 1): bool
    {
        if (!$this->track_inventory) {
            return true;
        }

        return (int) ($this->stock_quantity ?? 0) >= max(1, $quantity);
    }

    public function consumeInventory(int $quantity): void
    {
        if (!$this->track_inventory) {
            return;
        }

        $this->decrement('stock_quantity', max(1, $quantity));
    }

    public function restoreInventory(int $quantity): void
    {
        if (!$this->track_inventory) {
            return;
        }

        $this->increment('stock_quantity', max(1, $quantity));
    }

    private function timeToMinutes(string $value): ?int
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})/', trim($value), $matches)) {
            return null;
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];

        if ($hour > 23 || $minute > 59) {
            return null;
        }

        return ($hour * 60) + $minute;
    }
}
