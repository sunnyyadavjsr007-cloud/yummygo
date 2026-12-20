<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;

/** One priced line of a booking (base, variant, package, hourly, add-on, visit charge, inspection fee), saved as a snapshot. */
class BookingItem extends Model
{
    protected $table = 'service_booking_items';

    protected $fillable = ['booking_id', 'item_type', 'item_id', 'name_snapshot', 'quantity', 'unit_price', 'total', 'snapshot'];

    protected $casts = ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'total' => 'decimal:2', 'snapshot' => 'array'];
}
