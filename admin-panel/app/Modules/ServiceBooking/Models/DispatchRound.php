<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DispatchRound extends Model
{
    protected $table = 'service_dispatch_rounds';

    protected $fillable = ['booking_id', 'round_number', 'started_at', 'expires_at', 'status'];

    protected $casts = ['started_at' => 'datetime', 'expires_at' => 'datetime'];

    public function offers(): HasMany
    {
        return $this->hasMany(DispatchOffer::class, 'round_id');
    }
}
