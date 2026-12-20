<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GatewayConnectedAccount extends Model
{
    protected $fillable = [
        'user_id',
        'provider',
        'access_token_encrypted',
        'refresh_token_encrypted',
        'external_account_id',
        'status',
        'expires_at',
        'meta',
    ];

    protected $casts = [
        'access_token_encrypted' => 'encrypted',
        'refresh_token_encrypted' => 'encrypted',
        'expires_at' => 'datetime',
        'meta' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getAccessTokenAttribute(): ?string
    {
        return $this->access_token_encrypted;
    }

    public function getRefreshTokenAttribute(): ?string
    {
        return $this->refresh_token_encrypted;
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected';
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
