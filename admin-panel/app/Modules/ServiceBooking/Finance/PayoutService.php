<?php

namespace App\Modules\ServiceBooking\Finance;

use App\Models\User;
use App\Modules\ServiceBooking\Models\ProviderEarning;
use App\Modules\ServiceBooking\Models\ProviderPayout;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Support\AdminAudit;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\Money;
use App\Modules\ServiceBooking\Support\Outbox;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Paying providers. A payout bundles a provider's available earnings (money owed to them after commission, less any
 * cash commission they owe) and is sent to their VERIFIED bank account. The admin transfers the money and records the bank
 * reference; nothing is marked paid without one.
 */
class PayoutService
{
    public function __construct(private SettlementService $settlement)
    {
    }

    public function minimumMinor(): int
    {
        return Money::toMinor(MarketplaceSettings::float('service_min_payout'));
    }

    /** @throws RuleViolation */
    public function request(ServiceProvider $provider, string $by = 'provider', ?User $admin = null): ProviderPayout
    {
        return DB::transaction(function () use ($provider, $by, $admin) {
            ServiceProvider::whereKey($provider->id)->lockForUpdate()->firstOrFail();
            $bank = $provider->bank()->first();
            if (! $bank || ! $bank->isVerified()) {
                throw RuleViolation::of('Add your bank account and wait for it to be verified before asking for a payout.');
            }
            if (ProviderPayout::where('provider_id', $provider->id)->where('status', ProviderPayout::REQUESTED)->exists()) {
                throw RuleViolation::of('You already have a payout waiting to be paid.');
            }

            $earnings = ProviderEarning::where('provider_id', $provider->id)->where('status', ProviderEarning::AVAILABLE)->lockForUpdate()->get();
            $total = (int) $earnings->sum('net_minor');
            if ($total <= 0 || $total < $this->minimumMinor()) {
                throw RuleViolation::of('The smallest payout is ' . number_format(Money::fromMinor($this->minimumMinor()), \App\Models\AppSetting::currencyDecimals()) . '. You have ' . number_format(Money::fromMinor(max(0, $total)), \App\Models\AppSetting::currencyDecimals()) . ' available.');
            }

            $payout = ProviderPayout::create([
                'provider_id' => $provider->id, 'amount_minor' => $total, 'status' => ProviderPayout::REQUESTED, 'requested_by' => $by,
                'bank_snapshot' => ['account_holder' => $bank->account_holder, 'bank_name' => $bank->bank_name, 'ifsc' => $bank->ifsc, 'account_number' => $bank->maskedNumber()],
            ]);
            ProviderEarning::whereIn('id', $earnings->pluck('id'))->update(['status' => ProviderEarning::IN_PAYOUT, 'payout_id' => $payout->id]);
            if ($admin) {
                AdminAudit::record('payout.created', 'service_provider', $provider->id, null, ['payout_id' => $payout->id, 'amount' => Money::fromMinor($total)], null, $admin->id);
            }

            return $payout;
        });
    }

    /** The admin has sent the money and enters the bank reference. */
    public function markPaid(ProviderPayout $payout, User $admin, string $reference): ProviderPayout
    {
        if (trim($reference) === '') {
            throw RuleViolation::of('Enter the bank reference of the transfer.');
        }

        return DB::transaction(function () use ($payout, $admin, $reference) {
            $p = ProviderPayout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if ($p->status !== ProviderPayout::REQUESTED) {
                throw RuleViolation::coded('INVALID_STATE', 'This payout is not waiting to be paid.');
            }
            $p->forceFill(['status' => ProviderPayout::PAID, 'reference' => mb_substr($reference, 0, 120), 'processed_by' => $admin->id, 'processed_at' => now()])->save();
            ProviderEarning::where('payout_id', $p->id)->update(['status' => ProviderEarning::PAID]);
            Ledger::debit("payout-provider-{$p->id}", Ledger::PROVIDER, (int) $p->amount_minor, 'payout', null, (int) $p->provider_id, "Payout {$reference}", 'payout', $p->id);
            Ledger::debit("payout-escrow-{$p->id}", Ledger::ESCROW, (int) $p->amount_minor, 'payout', null, null, "Payout {$reference}", 'payout', $p->id);
            AdminAudit::record('payout.paid', 'service_provider', (int) $p->provider_id, null, ['payout_id' => $p->id, 'reference' => $reference], null, $admin->id);
            Outbox::emit('PayoutPaid', 'service_provider', (int) $p->provider_id, ['payout_id' => $p->id, 'amount' => Money::fromMinor((int) $p->amount_minor)]);

            return $p->refresh();
        });
    }

    /** The transfer did not happen (or is cancelled): the earnings go back to being available. */
    public function release(ProviderPayout $payout, User $admin, string $status, string $note): ProviderPayout
    {
        if (! in_array($status, [ProviderPayout::FAILED, ProviderPayout::CANCELLED], true) || trim($note) === '') {
            throw RuleViolation::of('A reason is required.');
        }

        return DB::transaction(function () use ($payout, $admin, $status, $note) {
            $p = ProviderPayout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if ($p->status !== ProviderPayout::REQUESTED) {
                throw RuleViolation::coded('INVALID_STATE', 'This payout is not waiting to be paid.');
            }
            ProviderEarning::where('payout_id', $p->id)->update(['status' => ProviderEarning::AVAILABLE, 'payout_id' => null]);
            $p->forceFill(['status' => $status, 'note' => mb_substr($note, 0, 255), 'processed_by' => $admin->id, 'processed_at' => now()])->save();
            AdminAudit::record('payout.' . $status, 'service_provider', (int) $p->provider_id, null, ['payout_id' => $p->id], $note, $admin->id);

            return $p->refresh();
        });
    }

    /** Creates a payout for every provider who is owed at least the minimum and has a verified bank account. @return int how many */
    public function generateAll(User $admin): int
    {
        $n = 0;
        foreach (ServiceProvider::query()->whereHas('bank', fn ($q) => $q->where('status', 'verified'))->get() as $provider) {
            try {
                $this->request($provider, 'admin', $admin);
                $n++;
            } catch (RuleViolation) {
                // nothing owed, below the minimum, or one is already waiting
            }
        }

        return $n;
    }
}
