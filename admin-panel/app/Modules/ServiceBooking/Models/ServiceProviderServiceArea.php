<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceProviderServiceArea extends Model
{
    protected $table = 'service_provider_service_areas';

    protected $fillable = ['provider_id', 'area_id', 'travel_radius_km', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'travel_radius_km' => 'integer'];

    public function area(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class, 'area_id');
    }
}
