<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A store's OWN category or subcategory. It is shown inside that store (its page and its menu filter) and nowhere else:
 * it is never a header, home section or admin-configured tile. It is filed under an admin category, and a restaurant's
 * is also mapped to a cuisine.
 */
class Category extends Model
{
    protected $fillable = [
        'restaurant_id', 'parent_id', 'global_category_id', 'global_subcategory_id', 'cuisine_id', 'name', 'image', 'tax_rate', 'commission_rate', 'display_order', 'is_active'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'display_order' => 'integer',
        'tax_rate' => 'decimal:2',
        'commission_rate' => 'decimal:2',
    ];

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function menuItems(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('display_order')->orderBy('name');
    }

    public function cuisine(): BelongsTo
    {
        return $this->belongsTo(Cuisine::class);
    }

    public function globalCategory(): BelongsTo
    {
        return $this->belongsTo(GlobalMenuCategory::class, 'global_category_id');
    }

    public function globalSubcategory(): BelongsTo
    {
        return $this->belongsTo(GlobalMenuCategory::class, 'global_subcategory_id');
    }

    /** "Starters › Soups" for a subcategory, the plain name for a main category. */
    public function getPathNameAttribute(): string
    {
        return $this->parent_id && $this->relationLoaded('parent') && $this->parent ? $this->parent->name . ' › ' . $this->name : $this->name;
    }
}
