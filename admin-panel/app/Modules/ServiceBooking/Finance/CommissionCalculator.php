<?php

namespace App\Modules\ServiceBooking\Finance;

use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\CommissionRule;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\Money;

/**
 * What the platform keeps from a job. The most specific active rule wins (provider + service, then provider, then
 * service, then the platform default). The commission is worked out on the price of the work (after discounts, before
 * tax) and can never exceed what the customer paid.
 */
class CommissionCalculator
{
    /** @return array{percent: float, fixed_minor: int, base_minor: int, commission_minor: int, rule_id: ?int} */
    public function forBooking(Booking $b, ?int $providerId = null, ?int $capMinor = null): array
    {
        $providerId ??= $b->provider_id;
        $coupon = (array) (((array) $b->meta)['coupon'] ?? []);
        $platformPaysDiscount = ($coupon['funded_by'] ?? '') === 'platform';
        $base = max(0, Money::toMinor($b->subtotal) - ($platformPaysDiscount ? 0 : Money::toMinor($b->discount)));
        $rule = $this->rule($providerId, (int) $b->service_catalog_item_id);

        $percent = $rule ? (float) $rule->percent : (float) MarketplaceSettings::float('service_default_commission_percent');
        $fixed = $rule ? (int) $rule->fixed_minor : 0;
        $commission = Money::percent($base, $percent) + $fixed;
        $commission = min($commission, $capMinor ?? Money::toMinor($b->total), $base + Money::toMinor($b->tax));

        return ['percent' => $percent, 'fixed_minor' => $fixed, 'base_minor' => $base, 'commission_minor' => max(0, $commission), 'rule_id' => $rule?->id];
    }

    /** Commission on a plain amount (used for a cancellation fee the provider is entitled to). */
    public function onAmount(int $amountMinor, ?int $providerId, ?int $serviceId): int
    {
        $rule = $this->rule($providerId, $serviceId);
        $percent = $rule ? (float) $rule->percent : (float) MarketplaceSettings::float('service_default_commission_percent');

        return min($amountMinor, Money::percent($amountMinor, $percent) + ($rule ? (int) $rule->fixed_minor : 0));
    }

    private function rule(?int $providerId, ?int $serviceId): ?CommissionRule
    {
        return CommissionRule::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('provider_id')->when($providerId, fn ($w) => $w->orWhere('provider_id', $providerId)))
            ->where(fn ($q) => $q->whereNull('service_id')->when($serviceId, fn ($w) => $w->orWhere('service_id', $serviceId)))
            ->get()
            // most specific first (provider+service, provider, service, default); the newest rule breaks a tie
            ->sortByDesc(fn ($r) => [($r->provider_id ? 2 : 0) + ($r->service_id ? 1 : 0), $r->id])
            ->first();
    }
}
