<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DriverCashCollectionBatch extends Model
{
    public const STATUS_SETTLED = 'settled';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_SHORT = 'short';
    public const STATUS_VOIDED = 'voided';

    protected $fillable = [
        'collection_number',
        'branch_id',
        'driver_id',
        'collected_by',
        'collector_role',
        'expected_amount',
        'received_amount',
        'difference_amount',
        'status',
        'payment_mode',
        'reference',
        'notes',
        'collected_at',
        'voided_by',
        'voided_at',
        'void_reason',
    ];

    protected $casts = [
        'expected_amount' => 'decimal:2',
        'received_amount' => 'decimal:2',
        'difference_amount' => 'decimal:2',
        'collected_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DriverCashCollectionItem::class, 'batch_id');
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_VOIDED;
    }
}
