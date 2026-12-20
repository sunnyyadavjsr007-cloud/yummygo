<?php

namespace App\Models;

use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceCategory extends Model
{
    protected $fillable = ['parent_id', 'name', 'slug', 'icon', 'image', 'card_color', 'description', 'sort_order', 'is_active', 'is_featured'];

    protected $casts = ['is_active' => 'boolean', 'is_featured' => 'boolean', 'sort_order' => 'integer'];

    protected static function booted(): void
    {
        static::saved(fn () => \App\Modules\ServiceBooking\Support\CatalogCache::bump());
        // the parent link has no database foreign key (see the catalog migration), so sub-categories are released here
        static::deleting(fn (self $c) => $c->children()->update(['parent_id' => null]));
        static::deleted(fn () => \App\Modules\ServiceBooking\Support\CatalogCache::bump());
    }

    public function parent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ServiceCatalogItem::class);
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
