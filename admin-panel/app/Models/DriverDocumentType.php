<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A paper a driver uploads for their vehicle: licence, RC, insurance, permit. */
class DriverDocumentType extends Model
{
    protected $fillable = ['name', 'slug', 'help', 'has_number', 'needs_expiry', 'sort_order', 'is_active'];

    protected $casts = ['has_number' => 'boolean', 'needs_expiry' => 'boolean', 'is_active' => 'boolean'];
}
