<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrescriptionQuote extends Model
{
    protected $fillable = [
        'prescription_request_id', 'restaurant_id', 'created_by', 'subtotal', 'delivery_fee', 'discount',
        'total', 'eta_minutes', 'note', 'valid_until', 'status', 'version',
    ];

    protected $casts = [
        'subtotal' => 'float',
        'delivery_fee' => 'float',
        'discount' => 'float',
        'total' => 'float',
        'valid_until' => 'datetime',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(PrescriptionRequest::class, 'prescription_request_id');
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PrescriptionQuoteItem::class);
    }

    public function isActionable(): bool
    {
        return $this->status === 'sent' && (! $this->valid_until || $this->valid_until->isFuture());
    }
}
