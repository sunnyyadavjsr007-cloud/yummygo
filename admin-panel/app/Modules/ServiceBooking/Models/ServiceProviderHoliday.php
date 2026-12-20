<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceProviderHoliday extends Model
{
    protected $table = 'service_provider_holidays';

    protected $fillable = ['provider_id', 'start_at', 'end_at', 'reason'];

    protected $casts = ['start_at' => 'datetime', 'end_at' => 'datetime'];
}
