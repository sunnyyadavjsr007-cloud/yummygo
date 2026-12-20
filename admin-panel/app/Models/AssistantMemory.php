<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssistantMemory extends Model
{
    protected $fillable = [
        'user_id',
        'key',
        'value',
        'source',
        'last_used_at',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
    ];
}
