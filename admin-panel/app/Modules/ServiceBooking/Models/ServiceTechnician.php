<?php

namespace App\Modules\ServiceBooking\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The person who does the job. Belongs to one provider; logs in with their own user account. */
class ServiceTechnician extends Model
{
    public const STATUSES = ['active', 'inactive', 'suspended'];

    protected $table = 'service_technicians';

    protected $fillable = ['provider_id', 'user_id', 'name', 'phone', 'photo', 'experience_years', 'status'];

    protected $casts = ['experience_years' => 'integer', 'rating' => 'float', 'jobs_completed' => 'integer'];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(ServiceOffering::class, 'service_technician_skills', 'technician_id', 'service_id')->withTimestamps();
    }

    public function availability(): HasMany
    {
        return $this->hasMany(ServiceTechnicianAvailability::class, 'technician_id')->orderBy('weekday')->orderBy('start_time');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
