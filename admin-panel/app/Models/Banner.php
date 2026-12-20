<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Banner extends Model
{
    protected $fillable = [
        'title', 'description', 'image', 'link', 'redirect_type', 'redirect_category_id', 'redirect_restaurant_id',
        'redirect_menu_item_id', 'display_order', 'is_active', 'start_date', 'end_date', 'banner_type',
        'layout_mode', 'image_ratio', 'banner_opacity', 'service_type', 'delivery_area_id', 'display_platform', 'banner_placement', 'target_subcategory_ids', 'target_section_keys'
    ];
    
    protected $casts = [
        'is_active' => 'boolean',
        'display_order' => 'integer',
        'image_ratio' => 'integer',
        'banner_opacity' => 'integer',
        'start_date' => 'datetime',
        'end_date' => 'datetime',
        'target_subcategory_ids' => 'array',
        'target_section_keys' => 'array',
    ];

    public function redirectCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'redirect_category_id');
    }

    public function redirectRestaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class, 'redirect_restaurant_id');
    }

    public function redirectMenuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'redirect_menu_item_id');
    }

    public function deliveryArea(): BelongsTo
    {
        return $this->belongsTo(DeliveryArea::class);
    }
    
    public function isActive(): bool
    {
        if (!$this->is_active) return false;
        
        if ($this->start_date && now()->lt($this->start_date)) return false;
        if ($this->end_date && now()->gt($this->end_date)) return false;
        
        return true;
    }
}
