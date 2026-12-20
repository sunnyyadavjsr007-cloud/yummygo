<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;

/** One thing a person was told. Always kept in the app, whether or not a push reached their phone. */
class ServiceNotification extends Model
{
    protected $table = 'service_notifications';

    protected $fillable = ['user_id', 'type', 'title', 'body', 'data', 'booking_id', 'dedupe_key'];

    protected $casts = ['data' => 'array', 'read_at' => 'datetime', 'pushed_at' => 'datetime'];
}
