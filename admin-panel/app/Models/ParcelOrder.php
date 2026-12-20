<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParcelOrder extends Model
{
    protected $fillable = [
        'order_id',
        'parcel_vehicle_type_id',
        'package_type',
        'weight_kg',
        'length_cm',
        'width_cm',
        'height_cm',
        'content',
        'is_fragile',
        'insurance_requested',
        'delivery_option',
        'pickup_address',
        'drop_address',
        'sender_name',
        'sender_phone',
        'receiver_name',
        'receiver_phone',
        'gst_number',
        'pickup_otp',
        'delivery_otp',
        'pickup_verified_at',
        'delivery_verified_at',
        'pricing_breakdown',
        'coupon_code',
        'declared_weight_kg',
        'actual_weight_kg',
        'weight_verified_by',
        'weight_verified_at',
        'weight_verification_status',
        'weight_adjustment_amount',
        'weight_proof_image',
    ];

    protected $casts = [
        'weight_kg' => 'decimal:2',
        'declared_weight_kg' => 'decimal:2',
        'actual_weight_kg' => 'decimal:2',
        'weight_verified_at' => 'datetime',
        'weight_adjustment_amount' => 'decimal:2',
        'length_cm' => 'decimal:2',
        'width_cm' => 'decimal:2',
        'height_cm' => 'decimal:2',
        'is_fragile' => 'boolean',
        'insurance_requested' => 'boolean',
        'pickup_address' => 'array',
        'drop_address' => 'array',
        'pickup_verified_at' => 'datetime',
        'delivery_verified_at' => 'datetime',
        'pricing_breakdown' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(ParcelVehicleType::class, 'parcel_vehicle_type_id');
    }

    public function weightVerifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'weight_verified_by');
    }
}
