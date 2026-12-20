<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrescriptionQuoteItem extends Model
{
    protected $fillable = [
        'prescription_quote_id', 'menu_item_id', 'name', 'quantity', 'unit_price', 'mrp', 'is_available',
        'is_substitute', 'substitute_for', 'is_rx_required', 'accepted',
    ];

    protected $casts = [
        'unit_price' => 'float',
        'mrp' => 'float',
        'is_available' => 'boolean',
        'is_substitute' => 'boolean',
        'is_rx_required' => 'boolean',
        'accepted' => 'boolean',
    ];

    public function quote(): BelongsTo
    {
        return $this->belongsTo(PrescriptionQuote::class, 'prescription_quote_id');
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
