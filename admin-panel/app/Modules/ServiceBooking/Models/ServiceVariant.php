<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceVariant extends CatalogModel
{
    protected $table = 'service_variants';

    protected $fillable = ['service_id', 'name', 'sku', 'price', 'duration_minutes', 'sort_order', 'is_active'];

    protected $casts = ['price' => 'decimal:2', 'is_active' => 'boolean', 'duration_minutes' => 'integer'];

    public function offering(): BelongsTo
    {
        return $this->belongsTo(ServiceOffering::class, 'service_id');
    }
}
