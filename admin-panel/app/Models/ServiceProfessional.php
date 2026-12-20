<?php

namespace App\Models;

use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceProfessional extends Model
{
    protected $fillable = ['user_id', 'name', 'phone', 'photo', 'category_ids', 'rating', 'jobs_completed', 'delivery_area_id', 'is_active'];

    protected $casts = ['category_ids' => 'array', 'is_active' => 'boolean', 'rating' => 'decimal:2'];

    public function bookings(): HasMany
    {
        return $this->hasMany(ServiceBooking::class);
    }

    public function handlesCategory(?int $categoryId): bool
    {
        $ids = array_map('intval', (array) $this->category_ids);

        return $categoryId === null || $ids === [] || in_array($categoryId, $ids, true);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo ? MediaStorage::url($this->photo) : null;
    }
}
