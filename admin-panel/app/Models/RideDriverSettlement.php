<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RideDriverSettlement extends Model
{
    protected $fillable = [
        'ride_booking_id', 'driver_id', 'payment_method', 'gross_fare', 'commission_percent', 'admin_commission',
        'driver_earning', 'cash_collected', 'owed_to_platform', 'status', 'withdrawal_id', 'settled_at', 'note',
    ];

    protected $casts = [
        'gross_fare' => 'decimal:2',
        'commission_percent' => 'decimal:2',
        'admin_commission' => 'decimal:2',
        'driver_earning' => 'decimal:2',
        'cash_collected' => 'decimal:2',
        'owed_to_platform' => 'decimal:2',
        'settled_at' => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(RideBooking::class, 'ride_booking_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function withdrawal(): BelongsTo
    {
        return $this->belongsTo(RideDriverWithdrawal::class, 'withdrawal_id');
    }

    /** What this ride moves on the driver's balance: an online ride adds the earning, a cash ride takes the commission off. */
    public function netEffect(): float
    {
        return $this->payment_method === 'cash'
            ? -round((float) $this->owed_to_platform, 2)
            : round((float) $this->driver_earning, 2);
    }
}
