<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceProviderBusiness extends Model
{
    protected $table = 'service_provider_business';

    protected $fillable = ['provider_id', 'legal_name', 'registration_number', 'gst_number', 'pan_number', 'business_address'];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }
}
