<?php

namespace App\Modules\ServiceBooking\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceProviderStaff extends Model
{
    protected $table = 'service_provider_staff';

    public const ROLES = ['manager', 'dispatcher', 'technician'];

    protected $fillable = ['provider_id', 'user_id', 'staff_role', 'status'];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
