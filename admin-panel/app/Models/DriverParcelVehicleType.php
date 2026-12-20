<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverParcelVehicleType extends Model
{
    protected $table = 'driver_parcel_vehicle_types';

    protected $fillable = [
        'driver_id',
        'parcel_vehicle_type_id',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(ParcelVehicleType::class, 'parcel_vehicle_type_id');
    }
}
