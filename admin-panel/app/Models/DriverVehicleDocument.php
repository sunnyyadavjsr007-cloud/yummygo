<?php

namespace App\Models;

use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverVehicleDocument extends Model
{
    protected $fillable = ['driver_vehicle_id', 'driver_document_type_id', 'file', 'number', 'expiry_date', 'status', 'reject_reason', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['expiry_date' => 'date', 'reviewed_at' => 'datetime'];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(DriverVehicle::class, 'driver_vehicle_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DriverDocumentType::class, 'driver_document_type_id');
    }

    public function getFileUrlAttribute(): ?string
    {
        return $this->file ? MediaStorage::url($this->file) : null;
    }

    public function isExpired(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->lt(now()->startOfDay());
    }
}
