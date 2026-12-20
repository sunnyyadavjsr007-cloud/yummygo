<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who does the job. A booking keeps its whole assignment history but has at most ONE active assignment (DB-enforced). */
class BookingAssignment extends Model
{
    protected $table = 'service_booking_assignments';

    protected $fillable = ['booking_id', 'provider_id', 'technician_id', 'assigned_by', 'assigned_via', 'accepted_at', 'status', 'is_active', 'released_reason', 'released_at'];

    protected $casts = ['accepted_at' => 'datetime', 'released_at' => 'datetime'];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }
}
