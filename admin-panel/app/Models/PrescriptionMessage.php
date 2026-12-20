<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrescriptionMessage extends Model
{
    protected $fillable = [
        'prescription_request_id', 'restaurant_id', 'sender_id', 'sender_role', 'body', 'read_at',
    ];

    protected $casts = ['read_at' => 'datetime'];
}
