<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverServiceRequest extends Model
{
    protected $fillable = ['driver_id', 'product', 'status', 'message', 'vehicle_type', 'vehicle_number', 'answers', 'documents', 'decision_note', 'decided_by', 'decided_at'];

    protected $casts = ['decided_at' => 'datetime', 'answers' => 'array', 'documents' => 'array'];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
