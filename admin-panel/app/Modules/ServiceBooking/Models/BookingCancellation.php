<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;

/** Cancellation is not a refund: this records the fee and what is owed back; the refund itself is tracked separately (M6). */
class BookingCancellation extends Model
{
    protected $table = 'service_booking_cancellations';

    protected $fillable = ['booking_id', 'cancelled_by', 'actor_type', 'reason', 'cancellation_fee', 'refund_amount'];

    protected $casts = ['cancellation_fee' => 'decimal:2', 'refund_amount' => 'decimal:2'];
}
