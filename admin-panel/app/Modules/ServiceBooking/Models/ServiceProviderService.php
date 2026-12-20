<?php

namespace App\Modules\ServiceBooking\Models;

use App\Modules\ServiceBooking\Enums\ListingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One provider's offer of one catalog service, with its own price and its own approval. */
class ServiceProviderService extends Model
{
    protected $table = 'service_provider_services';

    protected $fillable = ['provider_id', 'service_id', 'provider_price', 'pricing_config', 'approval_status', 'is_active', 'rejection_reason', 'reviewed_by', 'reviewed_at'];

    protected $casts = [
        'provider_price' => 'decimal:2', 'pricing_config' => 'array', 'is_active' => 'boolean',
        'approval_status' => ListingStatus::class, 'reviewed_at' => 'datetime',
    ];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(ServiceOffering::class, 'service_id');
    }
}
