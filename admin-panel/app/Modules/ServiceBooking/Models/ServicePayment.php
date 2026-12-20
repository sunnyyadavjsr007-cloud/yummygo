<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** One attempt to pay for a booking online. Amounts are whole paise. */
class ServicePayment extends Model
{
    public const PENDING = 'pending';
    public const PAID = 'paid';
    public const FAILED = 'failed';
    public const EXPIRED = 'expired';
    public const CANCELLED = 'cancelled';

    protected $table = 'service_payments';

    protected $fillable = ['booking_id', 'user_id', 'gateway', 'amount_minor', 'currency', 'gateway_order_id', 'client_payload', 'expires_at'];

    protected $hidden = ['gateway_payload'];

    protected $casts = ['amount_minor' => 'integer', 'client_payload' => 'array', 'gateway_payload' => 'array', 'expires_at' => 'datetime', 'paid_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(function (self $p) {
            $p->uuid ??= (string) Str::uuid();
            $p->status ??= self::PENDING;
        });
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::PENDING && (! $this->expires_at || $this->expires_at->isFuture());
    }
}
