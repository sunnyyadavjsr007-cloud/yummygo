<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServicePolicy extends CatalogModel
{
    protected $table = 'service_policies';

    protected $fillable = [
        'service_id', 'free_cancel_hours', 'late_cancel_fee_percent', 'reschedule_allowed',
        'reschedule_cutoff_hours', 'cancellation_policy', 'reschedule_policy', 'terms',
    ];

    protected $casts = [
        'free_cancel_hours' => 'integer', 'late_cancel_fee_percent' => 'decimal:4',
        'reschedule_allowed' => 'boolean', 'reschedule_cutoff_hours' => 'integer',
    ];

    public function offering(): BelongsTo
    {
        return $this->belongsTo(ServiceOffering::class, 'service_id');
    }

    /** The values saved on a booking when it is created, so later policy edits never change it. */
    public function snapshot(): array
    {
        return $this->only(['free_cancel_hours', 'late_cancel_fee_percent', 'reschedule_allowed', 'reschedule_cutoff_hours', 'cancellation_policy', 'reschedule_policy', 'terms']);
    }
}
