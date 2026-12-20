<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DriverVehicle extends Model
{
    public const STATUSES = ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'suspended' => 'Suspended', 'replaced' => 'Replaced'];

    protected $fillable = [
        'driver_id', 'driver_vehicle_class_id', 'vehicle_number', 'make', 'model', 'year', 'status', 'status_reason', 'is_legacy',
        'needs_review', 'review_note', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = ['is_legacy' => 'boolean', 'needs_review' => 'boolean', 'reviewed_at' => 'datetime'];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function vehicleClass(): BelongsTo
    {
        return $this->belongsTo(DriverVehicleClass::class, 'driver_vehicle_class_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(DriverVehicleDocument::class);
    }

    /** Working now: approved and not suspended. */
    public function isWorking(): bool
    {
        return $this->status === 'approved';
    }
}
