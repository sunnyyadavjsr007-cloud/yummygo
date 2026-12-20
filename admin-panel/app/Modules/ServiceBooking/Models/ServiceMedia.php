<?php

namespace App\Modules\ServiceBooking\Models;

use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceMedia extends CatalogModel
{
    protected $table = 'service_media';

    protected $fillable = ['service_id', 'file_path', 'media_type', 'sort_order'];

    public function offering(): BelongsTo
    {
        return $this->belongsTo(ServiceOffering::class, 'service_id');
    }

    public function getUrlAttribute(): ?string
    {
        return $this->file_path ? MediaStorage::url($this->file_path) : null;
    }
}
