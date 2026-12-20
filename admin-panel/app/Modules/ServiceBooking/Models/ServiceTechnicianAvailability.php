<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;

/** A weekly working window of a technician (0 = Sunday … 6 = Saturday). */
class ServiceTechnicianAvailability extends Model
{
    protected $table = 'service_technician_availability';

    protected $fillable = ['technician_id', 'weekday', 'start_time', 'end_time', 'is_available'];

    protected $casts = ['weekday' => 'integer', 'is_available' => 'boolean'];
}
