<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RideDriverWithdrawal extends Model
{
    protected $fillable = [
        'driver_id', 'amount', 'status', 'payout_account', 'settlement_ids', 'requested_note', 'admin_note',
        'reference', 'reviewed_by', 'reviewed_at', 'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payout_account' => 'array',
        'settlement_ids' => 'array',
        'reviewed_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(RideDriverSettlement::class, 'withdrawal_id');
    }
}
