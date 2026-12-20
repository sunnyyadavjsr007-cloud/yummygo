<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;

/** The booking timeline: every status change with who did it and why. Append-only. */
class BookingStatusLog extends Model
{
    protected $table = 'service_booking_status_logs';

    protected $fillable = ['booking_id', 'from_status', 'to_status', 'changed_by', 'actor_type', 'reason'];
}
