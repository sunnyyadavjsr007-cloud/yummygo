<?php

namespace App\Modules\ServiceBooking\Models;

use App\Modules\ServiceBooking\Enums\OfferStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One offer of one booking to one provider in one round. Offers are separate from confirmed bookings. */
class DispatchOffer extends Model
{
    protected $table = 'service_dispatch_offers';

    protected $fillable = ['round_id', 'booking_id', 'provider_id', 'offered_at', 'expires_at'];

    protected $casts = ['response_status' => OfferStatus::class, 'offered_at' => 'datetime', 'expires_at' => 'datetime', 'responded_at' => 'datetime'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(DispatchRound::class, 'round_id');
    }
}
