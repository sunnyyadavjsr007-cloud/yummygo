<?php

namespace App\Modules\ServiceBooking\Models;

use App\Modules\ServiceBooking\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money going back to a customer. Its status is not mass-assignable: it only moves through RefundService. */
class ServiceRefund extends Model
{
    protected $table = 'service_refunds';

    protected $fillable = ['booking_id', 'payment_id', 'amount_minor', 'reason', 'initiated_by', 'initiated_by_id', 'dedupe_key'];

    protected $casts = ['amount_minor' => 'integer', 'status' => RefundStatus::class, 'processed_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(fn (self $r) => $r->status ??= RefundStatus::Pending);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(ServicePayment::class, 'payment_id');
    }
}
