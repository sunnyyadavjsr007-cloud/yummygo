<?php

namespace App\Models;

use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\Model;

class RestaurantTag extends Model
{
    protected $table = 'restaurant_tags';

    protected $fillable = [
        'name',
        'image',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected $appends = ['image_url'];

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? MediaStorage::url($this->image) : null;
    }

    public function restaurants()
    {
        return $this->hasMany(Restaurant::class, 'restaurant_tag_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
