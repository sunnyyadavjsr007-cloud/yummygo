<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RideBooking extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_rating',
        'customer_feedback',
        'rated_at',
        'user_id',
        'driver_id',
        'ride_vehicle_type_id',
        'pickup_address',
        'pickup_lat',
        'pickup_lng',
        'drop_address',
        'drop_lat',
        'drop_lng',
        'distance_km',
        'duration_min',
        'fare',
        'payment_method',
        'payment_status',
        'status',
        'scheduled_at',
        'accepted_at',
        'completed_at',
        'cancelled_at',
        'meta',
        'ride_number',
        'start_pin',
        'booking_type',
        'ride_rental_package_id',
        'surge_multiplier',
        'cancel_reason',
    ];

    protected $casts = [
        'pickup_lat' => 'decimal:8',
        'pickup_lng' => 'decimal:8',
        'drop_lat' => 'decimal:8',
        'drop_lng' => 'decimal:8',
        'distance_km' => 'decimal:2',
        'duration_min' => 'integer',
        'fare' => 'decimal:2',
        'scheduled_at' => 'datetime',
        'accepted_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'meta' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(RideVehicleType::class, 'ride_vehicle_type_id');
    }

    public function rentalPackage(): BelongsTo
    {
        return $this->belongsTo(RideRentalPackage::class, 'ride_rental_package_id');
    }
}
