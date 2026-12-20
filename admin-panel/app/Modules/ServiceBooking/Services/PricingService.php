<?php

namespace App\Modules\ServiceBooking\Services;

use App\Modules\ServiceBooking\Enums\BookingType;
use App\Modules\ServiceBooking\Models\ServiceAddon;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\Money;
use App\Modules\ServiceBooking\Support\RuleViolation;

/**
 * The single place a booking's price is worked out. The server always recomputes: totals sent by a client are never
 * trusted. Order (blueprint section 14): base / variant / package / hourly, add-ons, visiting charge, discount, tax.
 * All arithmetic is on whole paise.
 */
class PricingService
{
    /**
     * @param array{variant_id?:int|null,package_id?:int|null,hours?:float|int|string|null,addons?:list<array{addon_id:int,quantity?:int}>} $input
     * @param int $discountMinor a discount already validated elsewhere (coupons arrive with the promotions milestone)
     * @return array{lines:list<array>,subtotal:float,discount:float,tax:float,total:float,tax_inclusive:bool,tax_rate:float|null,duration_minutes:int,advance_amount:float,booking_type:string,variant_id:int|null,package_id:int|null,hours:float|null,provider_id:int|null}
     */
    public function quote(ServiceOffering $offering, array $input, ?ServiceProvider $provider = null, int $discountMinor = 0): array
    {
        $offering->loadMissing(['variants', 'packages.items.includedService', 'addons', 'taxRule']);
        $type = $offering->type();
        $listing = $provider ? $provider->listings()->where('service_id', $offering->id)->first() : null;
        $providerPrice = $listing ? Money::toMinor($listing->provider_price) : null;

        $lines = [];
        $duration = (int) $offering->duration_mins;
        $hours = null;
        $variantId = $packageId = null;

        switch ($type) {
            case BookingType::Fixed:
                $active = $offering->variants->where('is_active', true);
                if (! empty($input['package_id'])) {
                    throw RuleViolation::of('This service has no packages.');
                }
                if ($active->isNotEmpty()) {
                    $variant = $active->firstWhere('id', (int) ($input['variant_id'] ?? 0));
                    if (! $variant) {
                        throw RuleViolation::of('Choose one of the available options for this service.');
                    }
                    $variantId = $variant->id;
                    $unit = Money::toMinor($variant->price);
                    $duration = (int) ($variant->duration_minutes ?: $duration);
                    $lines[] = $this->line('variant', $variant->id, $offering->name . ' - ' . $variant->name, 1, $unit);
                } else {
                    if (! empty($input['variant_id'])) {
                        throw RuleViolation::of('This service has no options to choose from.');
                    }
                    $unit = $providerPrice ?? Money::toMinor($offering->price);
                    $lines[] = $this->line('base', $offering->id, $offering->name, 1, $unit);
                }
                break;

            case BookingType::Hourly:
                $hours = $this->hours($offering, $input['hours'] ?? null);
                $rate = $providerPrice ?? Money::toMinor($offering->price);
                $lines[] = $this->line('hourly', $offering->id, $offering->name . ' (per hour)', $hours, $rate);
                $duration = (int) round($hours * 60);
                break;

            case BookingType::Quotation:
                if (! empty($input['addons'])) {
                    throw RuleViolation::of('Add-ons are chosen after the inspection, in the quotation.');
                }
                $fee = $providerPrice ?? Money::toMinor($offering->inspection_fee);
                $lines[] = $this->line('inspection', $offering->id, $offering->name . ' - inspection visit', 1, $fee);
                break;

            case BookingType::Package:
                $package = $offering->packages->where('is_active', true)->firstWhere('id', (int) ($input['package_id'] ?? 0));
                if (! $package) {
                    throw RuleViolation::of('Choose one of the available packages.');
                }
                $packageId = $package->id;
                $duration = (int) ($package->duration_minutes ?: $duration);
                $line = $this->line('package', $package->id, $offering->name . ' - ' . $package->name, 1, Money::toMinor($package->package_price));
                // what the package contained when it was booked, saved so later catalog edits cannot change this booking
                $line['snapshot'] = ['items' => $package->items->map(fn ($i) => ['service_id' => $i->included_service_id, 'name' => $i->includedService?->name, 'quantity' => (int) $i->quantity])->values()->all()];
                $lines[] = $line;
                break;
        }

        // add-ons
        $seen = [];
        foreach ((array) ($input['addons'] ?? []) as $row) {
            $addon = $offering->addons->where('is_active', true)->firstWhere('id', (int) ($row['addon_id'] ?? 0));
            if (! $addon) {
                throw RuleViolation::of('One of the selected add-ons is not available.');
            }
            if (isset($seen[$addon->id])) {
                throw RuleViolation::of("Add-on \"{$addon->name}\" was selected twice.");
            }
            $seen[$addon->id] = true;
            $qty = max(1, (int) ($row['quantity'] ?? 1));
            if ($qty > (int) $addon->max_quantity) {
                throw RuleViolation::of("You can add at most {$addon->max_quantity} of \"{$addon->name}\".");
            }
            $unit = Money::toMinor($addon->price);
            switch ($addon->pricing_type) {
                case 'per_hour':
                    if ($hours === null) {
                        throw RuleViolation::of("\"{$addon->name}\" is charged per hour and only applies to hourly services.");
                    }
                    $lines[] = $this->line('addon', $addon->id, $addon->name . ' (per hour)', $hours, $unit);
                    break;
                case 'per_unit':
                    $lines[] = $this->line('addon', $addon->id, $addon->name, $qty, $unit);
                    $duration += (int) $addon->duration_minutes * $qty;
                    break;
                default: // flat: charged once
                    if ($qty !== 1) {
                        throw RuleViolation::of("\"{$addon->name}\" is a one-off add-on; the quantity must be 1.");
                    }
                    $lines[] = $this->line('addon', $addon->id, $addon->name, 1, $unit);
                    $duration += (int) $addon->duration_minutes;
            }
        }

        // visiting charge
        $visit = Money::toMinor(MarketplaceSettings::float('service_visit_charge'));
        if ($visit > 0) {
            $lines[] = $this->line('visit', null, 'Visiting charge', 1, $visit);
        }

        $subtotal = array_sum(array_column($lines, 'total_minor'));
        $discount = min(max(0, $discountMinor), $subtotal);
        $taxable = $subtotal - $discount;

        $rule = $offering->taxRule && $offering->taxRule->is_active ? $offering->taxRule : null;
        $tax = 0;
        $inclusive = false;
        if ($rule && (float) $rule->rate > 0) {
            if ($rule->tax_inclusive) {
                $inclusive = true;
                $tax = Money::includedTax($taxable, $rule->rate); // already inside the price: the total does not change
            } else {
                $tax = Money::percent($taxable, $rule->rate);
            }
        }
        $total = $inclusive ? $taxable : $taxable + $tax;

        $advance = 0;
        if ($type === BookingType::Hourly && $offering->advance_percent !== null) {
            $advance = Money::percent($total, $offering->advance_percent);
        }

        return [
            'lines' => array_map(fn ($l) => $this->publicLine($l), $lines),
            'subtotal' => Money::fromMinor($subtotal),
            'discount' => Money::fromMinor($discount),
            'tax' => Money::fromMinor($tax),
            'total' => Money::fromMinor($total),
            'tax_inclusive' => $inclusive,
            'tax_rate' => $rule ? (float) $rule->rate : null,
            'duration_minutes' => max(10, $duration),
            'advance_amount' => Money::fromMinor($advance),
            'booking_type' => $type->value,
            'variant_id' => $variantId,
            'package_id' => $packageId,
            'hours' => $hours,
            'provider_id' => $provider?->id,
        ];
    }

    /** @return float hours, validated against the service's minimum / maximum / increment */
    private function hours(ServiceOffering $o, mixed $raw): float
    {
        if ($raw === null || $raw === '' || ! is_numeric($raw)) {
            throw RuleViolation::of('Enter how many hours you need.');
        }
        $h = round((float) $raw, 2);
        $min = (float) $o->min_hours;
        $inc = (float) $o->hour_increment;
        if ($h < $min) {
            throw RuleViolation::of("The minimum booking is {$min} hours.");
        }
        if ($o->max_hours !== null && $h > (float) $o->max_hours) {
            throw RuleViolation::of("The maximum booking is {$o->max_hours} hours.");
        }
        if ($inc > 0) {
            $steps = ($h - $min) / $inc;
            if (abs($steps - round($steps)) > 0.0001) {
                throw RuleViolation::of("Hours go up in steps of {$inc}, starting at {$min}.");
            }
        }

        return $h;
    }

    /** @return array{type:string,item_id:int|null,name:string,quantity:float,unit_minor:int,total_minor:int} */
    private function line(string $type, ?int $itemId, string $name, float|int $qty, int $unitMinor): array
    {
        return [
            'type' => $type, 'item_id' => $itemId, 'name' => $name, 'quantity' => (float) $qty,
            'unit_minor' => $unitMinor, 'total_minor' => (int) round($unitMinor * $qty),
        ];
    }

    private function publicLine(array $l): array
    {
        return [
            'type' => $l['type'], 'item_id' => $l['item_id'], 'name' => $l['name'], 'quantity' => $l['quantity'],
            'unit_price' => Money::fromMinor($l['unit_minor']), 'total' => Money::fromMinor($l['total_minor']),
        ] + (isset($l['snapshot']) ? ['snapshot' => $l['snapshot']] : []);
    }
}
