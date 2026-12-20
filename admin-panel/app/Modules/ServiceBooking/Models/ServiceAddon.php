<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceAddon extends CatalogModel
{
    protected $table = 'service_addons';

    public const PRICING_TYPES = ['flat', 'per_unit', 'per_hour'];

    protected $fillable = ['service_id', 'name', 'price', 'pricing_type', 'duration_minutes', 'max_quantity', 'sort_order', 'is_active'];

    protected $casts = ['price' => 'decimal:2', 'is_active' => 'boolean', 'duration_minutes' => 'integer', 'max_quantity' => 'integer'];

    public function offering(): BelongsTo
    {
        return $this->belongsTo(ServiceOffering::class, 'service_id');
    }
}
