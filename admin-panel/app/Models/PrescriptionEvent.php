<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrescriptionEvent extends Model
{
    protected $fillable = ['prescription_request_id', 'actor_id', 'event', 'meta'];

    protected $casts = ['meta' => 'array'];
}
