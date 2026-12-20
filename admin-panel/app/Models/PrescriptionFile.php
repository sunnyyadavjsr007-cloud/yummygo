<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrescriptionFile extends Model
{
    protected $fillable = ['prescription_request_id', 'path', 'mime', 'size'];

    public function request(): BelongsTo
    {
        return $this->belongsTo(PrescriptionRequest::class, 'prescription_request_id');
    }
}
