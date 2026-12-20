<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrescriptionRequest extends Model
{
    public const OPEN_STATUSES = ['requested', 'quoted'];

    protected $fillable = [
        'reference', 'customer_id', 'patient_name', 'note', 'typed_medicines', 'allow_substitutes',
        'delivery_address', 'delivery_lat', 'delivery_lng', 'customer_phone', 'routing', 'radius_km',
        'status', 'expires_at', 'escalated_at', 'accepted_quote_id', 'order_id',
    ];

    protected $casts = [
        'typed_medicines' => 'array',
        'allow_substitutes' => 'boolean',
        'delivery_lat' => 'float',
        'delivery_lng' => 'float',
        'expires_at' => 'datetime',
        'escalated_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(PrescriptionFile::class);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(PrescriptionRequestTarget::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(PrescriptionQuote::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PrescriptionEvent::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true)
            && (! $this->expires_at || $this->expires_at->isFuture());
    }
}
