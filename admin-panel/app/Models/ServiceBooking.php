<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceBooking extends Model
{
    public const STATUSES = ['confirmed', 'pro_assigned', 'arrived', 'in_progress', 'completed', 'cancelled'];

    protected $fillable = [
        'booking_number', 'user_id', 'service_catalog_item_id', 'service_professional_id', 'address_id', 'address_text',
        'latitude', 'longitude', 'scheduled_date', 'slot_start', 'slot_end', 'notes', 'amount', 'payment_method',
        'payment_status', 'status', 'start_pin', 'cancel_reason', 'assigned_at', 'arrived_at', 'started_at',
        'completed_at', 'cancelled_at', 'meta',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'amount' => 'decimal:2',
        'assigned_at' => 'datetime',
        'arrived_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'meta' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ServiceCatalogItem::class, 'service_catalog_item_id');
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(ServiceProfessional::class, 'service_professional_id');
    }

    public static function nextNumber(): string
    {
        do {
            $n = 'SB' . now()->format('ymd') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        } while (self::where('booking_number', $n)->exists());

        return $n;
    }
}
