<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;

/** A provider's time held for one booking. Capacity is enforced by counting these inside a locked transaction. */
class SlotReservation extends Model
{
    protected $table = 'service_slot_reservations';

    protected $fillable = ['provider_id', 'technician_id', 'booking_id', 'slot_start', 'slot_end', 'expires_at', 'status'];

    protected $casts = ['slot_start' => 'datetime', 'slot_end' => 'datetime', 'expires_at' => 'datetime'];
}
