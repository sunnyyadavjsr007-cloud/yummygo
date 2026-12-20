<?php

namespace App\Models;

use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of vehicle a driver can register (Bicycle, Bike, Auto, Cab, Mini Truck) and what it may do: food and grocery
 * delivery, which ride tiers it may take, which parcel types it may carry, and the documents it needs.
 */
class DriverVehicleClass extends Model
{
    protected $fillable = ['name', 'slug', 'image', 'allows_delivery', 'ride_vehicle_type_ids', 'parcel_vehicle_type_ids', 'document_type_ids', 'sort_order', 'is_active'];

    protected $casts = [
        'allows_delivery' => 'boolean', 'is_active' => 'boolean',
        'ride_vehicle_type_ids' => 'array', 'parcel_vehicle_type_ids' => 'array', 'document_type_ids' => 'array',
    ];

    public function getImageUrlAttribute(): ?string
    {
        return MediaStorage::url($this->image);
    }

    public function rideTypes()
    {
        return RideVehicleType::whereIn('id', $this->ride_vehicle_type_ids ?: [0])->orderBy('sort_order')->get();
    }

    public function parcelTypes()
    {
        return ParcelVehicleType::whereIn('id', $this->parcel_vehicle_type_ids ?: [0])->orderBy('max_weight_kg')->get();
    }

    public function documentTypes()
    {
        return DriverDocumentType::whereIn('id', $this->document_type_ids ?: [0])->orderBy('sort_order')->get();
    }

    public function allowsRide(int $rideTypeId): bool
    {
        return in_array($rideTypeId, array_map('intval', $this->ride_vehicle_type_ids ?? []), true);
    }

    public function allowsParcel(int $parcelTypeId): bool
    {
        return in_array($parcelTypeId, array_map('intval', $this->parcel_vehicle_type_ids ?? []), true);
    }
}
