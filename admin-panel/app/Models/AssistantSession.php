<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssistantSession extends Model
{
    protected $fillable = [
        'uuid',
        'user_id',
        'status',
        'language',
        'mode',
        'context',
        'last_activity_at',
    ];

    protected $casts = [
        'context' => 'array',
        'last_activity_at' => 'datetime',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(AssistantMessage::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toolCalls(): HasMany
    {
        return $this->hasMany(AssistantToolCall::class);
    }

    public function activeOrderDraft(): HasOne
    {
        return $this->hasOne(AssistantOrderDraft::class)->where('status', 'active')->latestOfMany();
    }
}
