<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class RideVehicleType extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'base_fare',
        'per_km_fare',
        'per_minute_fare',
        'minimum_fare',
        'capacity',
        'icon',
        'image',
        'eta_mins',
        'surge_multiplier',
        'admin_commission_percent',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'base_fare' => 'decimal:2',
        'per_km_fare' => 'decimal:2',
        'per_minute_fare' => 'decimal:2',
        'minimum_fare' => 'decimal:2',
        'capacity' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    protected $appends = ['image_url'];

    public function getImageUrlAttribute(): ?string
    {
        return \App\Services\MediaStorage::url($this->image);
    }

    protected static function booted(): void
    {
        static::saving(function (RideVehicleType $type): void {
            if (! $type->slug) {
                $type->slug = Str::slug($type->name);
            }
        });
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(RideBooking::class);
    }
}
