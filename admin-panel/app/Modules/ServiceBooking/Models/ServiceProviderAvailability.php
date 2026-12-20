<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;

/** A weekly working window of a provider (0 = Sunday … 6 = Saturday). A day can have several windows. */
class ServiceProviderAvailability extends Model
{
    protected $table = 'service_provider_availability';

    protected $fillable = ['provider_id', 'weekday', 'start_time', 'end_time', 'is_available'];

    protected $casts = ['weekday' => 'integer', 'is_available' => 'boolean'];
}
