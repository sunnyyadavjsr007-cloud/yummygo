<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssistantUsageCredit extends Model
{
    protected $fillable = [
        'user_id', 'order_id', 'source', 'granted_seconds', 'remaining_seconds', 'expires_at', 'reference',
    ];

    protected $casts = [
        'granted_seconds' => 'integer',
        'remaining_seconds' => 'integer',
        'expires_at' => 'datetime',
    ];
}
