<?php

namespace App\Modules\ServiceBooking\Finance;

use App\Modules\ServiceBooking\Enums\PaymentStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\ProviderEarning;
use App\Modules\ServiceBooking\Models\ServicePayment;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceRefund;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\Money;
use App\Modules\ServiceBooking\Support\Outbox;
use Illuminate\Support\Facades\DB;

/**
 * Works out what each finished job is worth to its provider.
 *   paid online : the platform holds the money. The provider is owed (price - commission).
 *   paid cash   : the provider kept the money. The provider owes the commission, which is taken from what they are owed later.
 * An earning is "pending" until the problem-reporting window has passed with nothing open, then "available" for payout.
 * A refund after the fact is booked as a separate adjustment, so history is never rewritten.
 */
class SettlementService
{
    public function __construct(private CommissionCalculator $commission)
    {
    }

    public function onCompleted(Booking $b): ?ProviderEarning
    {
        if (! $b->provider_id) {
            return null;
        }
        $paidMinor = (int) ServicePayment::where('booking_id', $b->id)->where('status', ServicePayment::PAID)->sum('amount_minor');
        $online = $b->payment_method === 'online' && $paidMinor > 0;
        $total = Money::toMinor($b->total);
        // a discount the platform pays for is still money the provider earns: the platform makes up the difference
        $coupon = (array) (((array) $b->meta)['coupon'] ?? []);
        $platformDiscount = ($coupon['funded_by'] ?? '') === 'platform' ? (int) ($coupon['discount_minor'] ?? 0) : 0;
        $gross = $total + $platformDiscount;
        $calc = $this->commission->forBooking($b, (int) $b->provider_id, $gross);
        $commission = $calc['commission_minor'];
        $net = $online ? $gross - $commission : $gross - $commission - $total;

        $earning = ProviderEarning::firstOrCreate(['dedupe_key' => "booking-{$b->id}"], [
            'booking_id' => $b->id, 'provider_id' => $b->provider_id, 'kind' => 'booking', 'collected_as' => $online ? 'online' : 'cash',
            'gross_minor' => $gross, 'commission_minor' => $commission, 'commission_percent' => $calc['percent'], 'net_minor' => $net,
            'status' => ProviderEarning::PENDING, 'available_at' => now()->addHours(max(0, MarketplaceSettings::int('service_payout_hold_hours'))),
        ]);
        if (! $earning->wasRecentlyCreated) {
            return $earning; // already booked
        }

        Ledger::credit("commission-{$b->id}", Ledger::REVENUE, $commission, 'commission', $b->id, null, "{$calc['percent']}% commission", 'earning', $earning->id);
        if ($platformDiscount > 0) {
            Ledger::debit("promo-{$b->id}", Ledger::REVENUE, $platformDiscount, 'promotion', $b->id, null, 'Discount paid by the platform', 'earning', $earning->id);
        }
        if ($online) {
            Ledger::credit("earning-{$b->id}", Ledger::PROVIDER, $net, 'earning', $b->id, (int) $b->provider_id, 'Paid online', 'earning', $earning->id);
        } else {
            // the provider collected the cash, so the platform's share is a debt on the provider's account (less any discount the platform covers)
            Ledger::credit("cash-settle-{$b->id}", Ledger::PROVIDER, $net, 'cash_collected', $b->id, (int) $b->provider_id, 'Cash collected: commission due', 'earning', $earning->id);
            if (! $b->payment_status->isPaid()) {
                $b->forceFill(['payment_status' => PaymentStatus::Captured])->save(); // the cash was handed over
            }
        }
        Outbox::emit('EarningRecorded', 'service_booking', $b->id, ['provider_id' => $b->provider_id, 'net' => Money::fromMinor($net)]);

        return $earning;
    }

    /** A customer cancelled late and owes a fee out of what they had paid. The provider gets it only if they had accepted the job. */
    public function onCancellationFee(Booking $b, int $feeMinor, ?int $providerId, bool $providerHadAccepted): void
    {
        if ($feeMinor <= 0) {
            return;
        }
        if (! $providerId || ! $providerHadAccepted) {
            Ledger::credit("cancel-fee-{$b->id}", Ledger::REVENUE, $feeMinor, 'cancellation_fee', $b->id, null, 'Late cancellation fee');

            return;
        }
        $commission = $this->commission->onAmount($feeMinor, $providerId, (int) $b->service_catalog_item_id);
        $net = $feeMinor - $commission;
        $earning = ProviderEarning::firstOrCreate(['dedupe_key' => "fee-{$b->id}"], [
            'booking_id' => $b->id, 'provider_id' => $providerId, 'kind' => 'fee', 'collected_as' => 'online',
            'gross_minor' => $feeMinor, 'commission_minor' => $commission, 'commission_percent' => 0, 'net_minor' => $net,
            'status' => ProviderEarning::PENDING, 'available_at' => now()->addHours(max(0, MarketplaceSettings::int('service_payout_hold_hours'))),
        ]);
        if ($earning->wasRecentlyCreated) {
            Ledger::credit("cancel-fee-commission-{$b->id}", Ledger::REVENUE, $commission, 'cancellation_fee', $b->id, null, 'Late cancellation fee (commission)', 'earning', $earning->id);
            Ledger::credit("cancel-fee-earning-{$b->id}", Ledger::PROVIDER, $net, 'earning', $b->id, $providerId, 'Late cancellation fee', 'earning', $earning->id);
        }
    }

    /** Money went back to the customer after the job was booked as earned: take the provider's share of it back too. */
    public function onRefund(Booking $b, ServiceRefund $refund): void
    {
        $earning = ProviderEarning::where('booking_id', $b->id)->where('kind', 'booking')->first();
        if (! $earning || $earning->gross_minor <= 0) {
            return;
        }
        $amount = (int) $refund->amount_minor;
        $paid = max(1, (int) ServicePayment::where('booking_id', $b->id)->where('status', ServicePayment::PAID)->sum('amount_minor'));
        // the provider gives back the same share of a refund as they got of the payment
        $providerPart = max(0, (int) round(max(0, (int) $earning->net_minor) * $amount / $paid));
        $commissionPart = $amount - $providerPart;

        $adj = ProviderEarning::firstOrCreate(['dedupe_key' => "refund-{$refund->id}"], [
            'booking_id' => $b->id, 'provider_id' => $earning->provider_id, 'kind' => 'adjustment', 'collected_as' => $earning->collected_as,
            'gross_minor' => -$amount, 'commission_minor' => -$commissionPart, 'commission_percent' => 0, 'net_minor' => -$providerPart,
            'status' => ProviderEarning::AVAILABLE, 'available_at' => now(), // a debt applies at once
        ]);
        if ($adj->wasRecentlyCreated) {
            Ledger::debit("refund-reversal-provider-{$refund->id}", Ledger::PROVIDER, $providerPart, 'reversal', $b->id, (int) $earning->provider_id, 'Refund to customer', 'refund', $refund->id);
            Ledger::debit("refund-reversal-revenue-{$refund->id}", Ledger::REVENUE, $commissionPart, 'reversal', $b->id, null, 'Refund to customer', 'refund', $refund->id);
        }
    }

    /** Earnings whose waiting period is over (and with nothing open against the booking) become payable. @return int how many */
    public function releaseDue(): int
    {
        $n = 0;
        $due = ProviderEarning::where('status', ProviderEarning::PENDING)->where('available_at', '<=', now())->limit(500)->get();
        foreach ($due as $e) {
            $open = DB::table('service_booking_issues')->where('booking_id', $e->booking_id)->where('status', 'open')->exists();
            if (! $open) {
                $e->forceFill(['status' => ProviderEarning::AVAILABLE])->save();
                $n++;
            }
        }

        return $n;
    }

    /** @return array{available: int, pending: int, in_payout: int, paid: int} paise */
    public function balance(ServiceProvider $p): array
    {
        $sum = fn (string $status) => (int) ProviderEarning::where('provider_id', $p->id)->where('status', $status)->sum('net_minor');

        return ['available' => $sum('available'), 'pending' => $sum('pending'), 'in_payout' => $sum('in_payout'), 'paid' => $sum('paid')];
    }
}
