<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrescriptionRequestTarget extends Model
{
    protected $fillable = [
        'prescription_request_id', 'restaurant_id', 'status', 'rx_status', 'verified_by', 'verified_at',
        'rx_reject_reason', 'decline_reason', 'viewed_at',
    ];

    protected $casts = ['verified_at' => 'datetime', 'viewed_at' => 'datetime'];

    public function request(): BelongsTo
    {
        return $this->belongsTo(PrescriptionRequest::class, 'prescription_request_id');
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
