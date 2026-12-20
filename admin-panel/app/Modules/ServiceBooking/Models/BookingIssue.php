<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A dispute or a reported no-show waiting for (or past) an admin's decision. */
class BookingIssue extends Model
{
    protected $table = 'service_booking_issues';

    protected $fillable = ['booking_id', 'type', 'raised_by_type', 'raised_by', 'reason', 'status', 'resolution', 'resolution_note', 'resolved_by', 'resolved_at'];

    protected $casts = ['resolved_at' => 'datetime'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }
}
