<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A section saved from the home builder so it can be dropped into any layout later. */
class HomeBuilderTemplate extends Model
{
    protected $fillable = ['name', 'service_slug', 'section', 'created_by'];

    protected $casts = ['section' => 'array'];
}
