<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one completed booking is worth to its provider. Moves pending -> available -> in_payout -> paid (or reversed). */
class ProviderEarning extends Model
{
    public const PENDING = 'pending';
    public const AVAILABLE = 'available';
    public const IN_PAYOUT = 'in_payout';
    public const PAID = 'paid';
    public const REVERSED = 'reversed';

    protected $table = 'service_earnings';

    protected $guarded = [];

    protected $casts = ['gross_minor' => 'integer', 'commission_minor' => 'integer', 'net_minor' => 'integer', 'commission_percent' => 'float', 'available_at' => 'datetime'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }
}
