<?php

namespace App\Modules\ServiceBooking\Models;

/** A configurable tax rate. Nothing is hard-coded: the admin sets rates after tax classification. */
class ServiceTaxRule extends CatalogModel
{
    protected $table = 'service_tax_rules';

    protected $fillable = ['name', 'rate', 'tax_inclusive', 'is_active'];

    protected $casts = ['rate' => 'decimal:4', 'tax_inclusive' => 'boolean', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        parent::booted();
        // no database foreign key on service_catalog_items.tax_rule_id (see the catalog migration): detach here
        static::deleting(fn (self $r) => ServiceOffering::where('tax_rule_id', $r->id)->update(['tax_rule_id' => null]));
    }
}
