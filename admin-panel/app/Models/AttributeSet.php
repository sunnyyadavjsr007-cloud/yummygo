<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttributeSet extends Model
{
    protected $fillable = ['name', 'service_type', 'attribute_ids', 'is_active'];

    protected $casts = ['attribute_ids' => 'array', 'is_active' => 'boolean'];

    /** @return \Illuminate\Support\Collection<int, ProductAttribute> in the order the set lists them */
    public function attributes()
    {
        $ids = array_map('intval', $this->attribute_ids ?? []);
        if (! $ids) {
            return collect();
        }
        $byId = ProductAttribute::whereIn('id', $ids)->where('is_active', true)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $byId->get($id))->filter()->values();
    }
}
