<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceSlotTemplate extends Model
{
    protected $fillable = ['label', 'start_time', 'end_time', 'capacity', 'is_active'];

    public function setStartTimeAttribute($v): void
    {
        $this->attributes['start_time'] = date('H:i:s', strtotime((string) $v));
    }

    public function setEndTimeAttribute($v): void
    {
        $this->attributes['end_time'] = date('H:i:s', strtotime((string) $v));
    }

    protected $casts = ['is_active' => 'boolean', 'capacity' => 'integer'];
}
