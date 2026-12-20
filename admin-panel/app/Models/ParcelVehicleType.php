<?php

namespace App\Models;

use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ParcelVehicleType extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'icon',
        'image',
        'max_weight_kg',
        'min_weight_kg',
        'max_length_cm',
        'max_width_cm',
        'max_height_cm',
        'extra_weight_rate',
        'weight_tolerance_percent',
        'free_waiting_minutes',
        'waiting_charge_per_min',
        'loading_help_available',
        'loading_help_charge',
        'base_fare',
        'per_km_fare',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'max_weight_kg' => 'decimal:2',
        'min_weight_kg' => 'decimal:2',
        'extra_weight_rate' => 'decimal:2',
        'weight_tolerance_percent' => 'decimal:2',
        'waiting_charge_per_min' => 'decimal:2',
        'loading_help_charge' => 'decimal:2',
        'loading_help_available' => 'boolean',
        'base_fare' => 'decimal:2',
        'per_km_fare' => 'decimal:2',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    protected $appends = [
        'image_url',
    ];

    protected static function booted(): void
    {
        static::saving(function (ParcelVehicleType $type): void {
            if (! $type->slug) {
                $type->slug = Str::slug($type->name);
            }
        });
    }

    /**
     * The vehicle type a parcel of this weight belongs on: the smallest active type that can carry it. Used whenever an
     * order has no vehicle type, so no parcel is ever left without a weight limit to check against.
     */
    public static function bestFor(float $weightKg): ?self
    {
        $types = static::query()->where('is_active', true)->orderBy('max_weight_kg')->orderBy('sort_order')->get();

        return $types->first(fn (self $t) => (float) $t->max_weight_kg >= $weightKg && (float) $t->min_weight_kg <= $weightKg)
            ?? $types->first(fn (self $t) => (float) $t->max_weight_kg >= $weightKg)
            ?? $types->last();
    }

    public function getImageUrlAttribute(): ?string
    {
        return MediaStorage::url($this->image);
    }

    public function parcelOrders(): HasMany
    {
        return $this->hasMany(ParcelOrder::class);
    }
}
