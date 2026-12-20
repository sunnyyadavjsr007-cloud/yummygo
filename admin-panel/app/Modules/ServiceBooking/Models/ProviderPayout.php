<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Money paid to a provider, made up of their available earnings. */
class ProviderPayout extends Model
{
    public const REQUESTED = 'requested';
    public const PAID = 'paid';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';

    protected $table = 'service_payouts';

    protected $guarded = [];

    protected $casts = ['amount_minor' => 'integer', 'bank_snapshot' => 'array', 'processed_at' => 'datetime'];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(ProviderEarning::class, 'payout_id');
    }
}
