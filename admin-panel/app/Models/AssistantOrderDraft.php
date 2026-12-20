<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssistantOrderDraft extends Model
{
    protected $fillable = [
        'uuid',
        'assistant_session_id',
        'user_id',
        'restaurant_id',
        'order_id',
        'status',
        'commerce_state',
        'intent',
        'order_type',
        'address_id',
        'payment_method',
        'coupon_code',
        'items',
        'slots',
        'cards',
        'restaurant_candidates',
        'menu_candidates',
        'active_slot',
        'customization_slots',
        'confidence_scores',
        'clarification_history',
        'interrupted_topic_stack',
        'last_safe_action',
        'confirmation_level',
        'language',
        'quote',
        'quote_expires_at',
        'requires_confirmation',
        'confirmed_at',
        'idempotency_key',
    ];

    protected $casts = [
        'items' => 'array',
        'slots' => 'array',
        'cards' => 'array',
        'restaurant_candidates' => 'array',
        'menu_candidates' => 'array',
        'customization_slots' => 'array',
        'confidence_scores' => 'array',
        'clarification_history' => 'array',
        'interrupted_topic_stack' => 'array',
        'last_safe_action' => 'array',
        'quote' => 'array',
        'quote_expires_at' => 'datetime',
        'requires_confirmation' => 'boolean',
        'confirmed_at' => 'datetime',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(AssistantSession::class, 'assistant_session_id');
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
