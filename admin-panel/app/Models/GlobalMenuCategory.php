<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GlobalMenuCategory extends Model
{
    use \App\Models\Concerns\RecordsSyncChanges;

    public const SYNC_ENTITY = 'categories';

    protected $fillable = [
        'parent_id',
        'cuisine_id',
        'service_type',
        'name',
        'slug',
        'description',
        'image',
        'card_background_color',
        'card_background_image',
        'card_text_color',
        'tax_rate',
        'commission_rate',
        'display_order',
        'is_active',
        'icon',
        'banner',
        'is_featured',
        'seo_title',
        'seo_description',
        'default_attribute_set_id',
        'header_bg_color',
        'header_font_color',
        'search_hints',
    ];

    protected $casts = [
        'display_order' => 'integer',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'search_hints' => 'array',
        'tax_rate' => 'decimal:2',
        'commission_rate' => 'decimal:2',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function cuisine(): BelongsTo
    {
        return $this->belongsTo(Cuisine::class, 'cuisine_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('display_order')->orderBy('name');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeParents($query)
    {
        return $query->whereNull('parent_id');
    }
}
