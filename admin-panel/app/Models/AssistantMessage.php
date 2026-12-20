<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssistantMessage extends Model
{
    protected $fillable = [
        'assistant_session_id',
        'user_id',
        'role',
        'content',
        'language',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];
}
