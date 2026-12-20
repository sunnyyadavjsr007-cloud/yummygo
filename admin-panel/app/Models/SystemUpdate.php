<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemUpdate extends Model
{
    protected $fillable = [
        'version',
        'notes',
        'filename',
        'migrations_run',
        'status',
        'error_message',
        'applied_at',
    ];

    protected $casts = [
        'applied_at' => 'datetime',
        'migrations_run' => 'integer',
    ];
}
