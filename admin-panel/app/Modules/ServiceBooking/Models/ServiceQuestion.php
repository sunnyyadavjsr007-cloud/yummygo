<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceQuestion extends CatalogModel
{
    protected $table = 'service_questions';

    public const TYPES = ['text', 'number', 'select', 'multiselect', 'boolean', 'photo'];

    protected $fillable = ['service_id', 'question', 'question_type', 'is_required', 'sort_order'];

    protected $casts = ['is_required' => 'boolean'];

    public function offering(): BelongsTo
    {
        return $this->belongsTo(ServiceOffering::class, 'service_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(ServiceQuestionOption::class, 'question_id')->orderBy('sort_order')->orderBy('id');
    }

    public function hasChoices(): bool
    {
        return in_array($this->question_type, ['select', 'multiselect'], true);
    }
}
