<?php

namespace App\Models;

use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceCatalogItem extends Model
{
    protected $fillable = [
        'service_category_id', 'name', 'slug', 'description', 'image', 'duration_mins', 'price', 'mrp',
        'rating', 'bookings_count', 'warranty_days', 'inclusions', 'is_popular', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'mrp' => 'decimal:2',
        'rating' => 'decimal:2',
        'inclusions' => 'array',
        'is_popular' => 'boolean',
        'is_active' => 'boolean',
        'duration_mins' => 'integer',
        'warranty_days' => 'integer',
        'bookings_count' => 'integer',
    ];

    protected static function booted(): void
    {
        // legacy admin screens write through this model; keep the public catalog cache honest
        static::saved(fn () => \App\Modules\ServiceBooking\Support\CatalogCache::bump());
        static::deleted(fn () => \App\Modules\ServiceBooking\Support\CatalogCache::bump());
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? MediaStorage::url($this->image) : null;
    }
}
