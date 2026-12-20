<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RideRentalPackage extends Model
{
    protected $fillable = ['name', 'hours', 'km_included', 'price', 'extra_km_fare', 'extra_hour_fare', 'ride_vehicle_type_id', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'price' => 'decimal:2', 'extra_km_fare' => 'decimal:2', 'extra_hour_fare' => 'decimal:2'];

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(RideVehicleType::class, 'ride_vehicle_type_id');
    }
}
