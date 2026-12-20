<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssistantToolCall extends Model
{
    protected $fillable = [
        'assistant_session_id',
        'user_id',
        'call_id',
        'idempotency_key',
        'tool_name',
        'arguments',
        'result_summary',
        'status',
        'duration_ms',
    ];

    protected $casts = [
        'arguments' => 'array',
        'result_summary' => 'array',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(AssistantSession::class, 'assistant_session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
