<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;

class BookingReschedule extends Model
{
    protected $table = 'service_booking_reschedules';

    protected $fillable = ['booking_id', 'old_start', 'new_start', 'requested_by', 'actor_type', 'status'];

    protected $casts = ['old_start' => 'datetime', 'new_start' => 'datetime'];
}
