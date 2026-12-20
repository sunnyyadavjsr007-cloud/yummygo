<?php

namespace App\Models;

use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Brand extends Model
{
    use \App\Models\Concerns\RecordsSyncChanges;

    public const SYNC_ENTITY = 'brands';

    protected $fillable = [
        'service_type',
        'name',
        'slug',
        'description',
        'image',
        'is_active',
        'display_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'display_order' => 'integer',
    ];

    protected $appends = [
        'image_url',
    ];

    protected static function booted(): void
    {
        static::saving(function (Brand $brand) {
            $brand->service_type = $brand->service_type ?: 'grocery';
            $brand->slug = $brand->slug ?: Str::slug($brand->name);
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeGrocery(Builder $query): Builder
    {
        return $query->where('service_type', 'grocery');
    }

    public function menuItems(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }

    public function masterMenuItems(): HasMany
    {
        return $this->hasMany(MasterMenuItem::class);
    }

    public function getImageUrlAttribute(): ?string
    {
        return MediaStorage::url($this->image);
    }
}
