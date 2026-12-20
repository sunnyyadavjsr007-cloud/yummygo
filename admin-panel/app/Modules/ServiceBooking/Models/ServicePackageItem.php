<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServicePackageItem extends CatalogModel
{
    protected $table = 'service_package_items';

    protected $fillable = ['package_id', 'included_service_id', 'quantity'];

    protected $casts = ['quantity' => 'integer'];

    public function package(): BelongsTo
    {
        return $this->belongsTo(ServicePackage::class, 'package_id');
    }

    public function includedService(): BelongsTo
    {
        return $this->belongsTo(ServiceOffering::class, 'included_service_id');
    }
}
