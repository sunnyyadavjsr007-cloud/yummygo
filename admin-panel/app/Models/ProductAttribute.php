<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A question a product answers (Weight, Colour, Pack size). Attribute sets group them per kind of product. */
class ProductAttribute extends Model
{
    public const TYPES = [
        'text' => 'Text',
        'number' => 'Number',
        'select' => 'Choose one',
        'multiselect' => 'Choose many',
        'color' => 'Colour',
        'yesno' => 'Yes / No',
    ];

    protected $fillable = ['name', 'slug', 'input_type', 'options', 'unit', 'service_type', 'is_required', 'is_filterable', 'sort_order', 'is_active'];

    protected $casts = ['options' => 'array', 'is_required' => 'boolean', 'is_filterable' => 'boolean', 'is_active' => 'boolean'];

    public function hasOptions(): bool
    {
        return in_array($this->input_type, ['select', 'multiselect', 'color'], true);
    }

    public function scopeForService($q, ?string $service)
    {
        return $q->where(fn ($w) => $w->whereNull('service_type')->when($service, fn ($x) => $x->orWhere('service_type', $service)));
    }
}
