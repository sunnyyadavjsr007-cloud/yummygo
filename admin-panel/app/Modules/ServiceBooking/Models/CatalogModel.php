<?php

namespace App\Modules\ServiceBooking\Models;

use App\Modules\ServiceBooking\Support\CatalogCache;
use Illuminate\Database\Eloquent\Model;

/** Base of the catalog models: any change invalidates the public catalog cache. */
abstract class CatalogModel extends Model
{
    protected static function booted(): void
    {
        $bump = fn () => CatalogCache::bump();
        static::saved($bump);
        static::deleted($bump);
    }
}
