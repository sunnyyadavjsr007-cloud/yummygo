<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServicePackage extends CatalogModel
{
    protected $table = 'service_packages';

    protected $fillable = ['service_id', 'name', 'description', 'package_price', 'duration_minutes', 'sort_order', 'is_active'];

    protected $casts = ['package_price' => 'decimal:2', 'is_active' => 'boolean', 'duration_minutes' => 'integer'];

    public function offering(): BelongsTo
    {
        return $this->belongsTo(ServiceOffering::class, 'service_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ServicePackageItem::class, 'package_id');
    }
}
