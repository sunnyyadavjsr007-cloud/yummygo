<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;

/** The code the customer shows the technician on arrival. Encrypted at rest; only the customer's view can read it. */
class BookingArrivalCode extends Model
{
    protected $table = 'service_booking_arrival_codes';

    protected $fillable = ['booking_id', 'code_encrypted', 'expires_at', 'attempts', 'locked_until', 'verified_at'];

    protected $hidden = ['code_encrypted'];

    protected $casts = ['expires_at' => 'datetime', 'locked_until' => 'datetime', 'verified_at' => 'datetime', 'attempts' => 'integer'];
}
