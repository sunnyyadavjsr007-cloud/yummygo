<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceCity extends Model
{
    protected $table = 'service_cities';

    protected $fillable = ['name', 'state', 'country', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function areas(): HasMany
    {
        return $this->hasMany(ServiceArea::class, 'city_id');
    }
}
