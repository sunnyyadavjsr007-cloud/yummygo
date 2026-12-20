<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What the platform keeps. A rule can name a provider, a service, both, or neither (the platform default). */
class CommissionRule extends Model
{
    protected $table = 'service_commission_rules';

    protected $fillable = ['provider_id', 'service_id', 'percent', 'fixed_minor', 'is_active', 'note'];

    protected $casts = ['percent' => 'float', 'fixed_minor' => 'integer', 'is_active' => 'boolean'];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(ServiceOffering::class, 'service_id');
    }
}
