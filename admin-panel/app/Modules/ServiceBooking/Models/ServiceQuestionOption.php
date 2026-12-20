<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceQuestionOption extends CatalogModel
{
    protected $table = 'service_question_options';

    protected $fillable = ['question_id', 'option_label', 'option_value', 'sort_order'];

    public function question(): BelongsTo
    {
        return $this->belongsTo(ServiceQuestion::class, 'question_id');
    }
}
