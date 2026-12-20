<?php

namespace App\Models;

use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\Model;

class HomePromo extends Model
{
    protected $fillable = [
        'name',
        'service_type',
        'promo_image',
        'category_ids',
        'menu_item_ids',
        'display_order',
        'is_active',
    ];

    protected $casts = [
        'category_ids' => 'array',
        'menu_item_ids' => 'array',
        'display_order' => 'integer',
        'is_active' => 'boolean',
    ];

    protected $appends = [
        'promo_image_url',
    ];

    public function getPromoImageUrlAttribute(): ?string
    {
        return $this->promo_image ? MediaStorage::url($this->promo_image) : null;
    }
}