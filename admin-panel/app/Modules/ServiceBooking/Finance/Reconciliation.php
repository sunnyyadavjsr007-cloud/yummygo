<?php

namespace App\Modules\ServiceBooking\Finance;

use App\Modules\ServiceBooking\Models\LedgerEntry;
use Illuminate\Support\Facades\DB;

/**
 * Checks that the books agree with the facts. Run every night (and on the Health page): money that does not add up is
 * found within a day, not at the end of the year. Each check says what it found and what to do about it.
 */
class Reconciliation
{
    /** @return list<array{label: string, status: string, detail: string, fix: ?string}> status: ok | warn | bad */
    public function run(): array
    {
        return [
            $this->balance(),
            $this->everyPaymentBooked(),
            $this->refundsWithinPayments(),
            $this->failedRefunds(),
            $this->oldPayouts(),
            $this->undeliveredEvents(),
            $this->bookingsNeedingAttention(),
        ];
    }

    public function worst(array $checks): string
    {
        $levels = array_column($checks, 'status');

        return in_array('bad', $levels, true) ? 'bad' : (in_array('warn', $levels, true) ? 'warn' : 'ok');
    }

    /**
     * The money we hold must equal what we owe providers, plus our own income, plus money that is still "in flight":
     *  - on a booking that is not finished yet, everything that was paid and not returned;
     *  - on a finished one (earned, or cancelled), only refunds that have been decided but not yet sent.
     * Any other difference is an error somewhere.
     */
    private function balance(): array
    {
        $escrow = Ledger::balance(Ledger::ESCROW);
        $provider = Ledger::balance(Ledger::PROVIDER);
        $revenue = Ledger::balance(Ledger::REVENUE);

        $paid = DB::table('service_payments')->where('status', 'paid')->groupBy('booking_id')->selectRaw('booking_id, sum(amount_minor) as s')->pluck('s', 'booking_id');
        $processed = DB::table('service_refunds')->where('status', 'processed')->groupBy('booking_id')->selectRaw('booking_id, sum(amount_minor) as s')->pluck('s', 'booking_id');
        $pending = DB::table('service_refunds')->whereNotIn('status', ['processed', 'rejected'])->groupBy('booking_id')->selectRaw('booking_id, sum(amount_minor) as s')->pluck('s', 'booking_id');
        $earned = DB::table('service_earnings')->distinct()->pluck('booking_id')->flip();
        $feeKept = LedgerEntry::where('entry_type', 'cancellation_fee')->whereNotNull('booking_id')->distinct()->pluck('booking_id')->flip();
        $ended = DB::table('service_bookings')->whereIn('id', $paid->keys())->whereIn('status', ['cancelled', 'closed', 'expired', 'failed', 'rejected'])->pluck('id')->flip();

        $inFlight = 0;
        foreach ($paid as $bookingId => $amount) {
            $finished = isset($earned[$bookingId]) || isset($feeKept[$bookingId]) || isset($ended[$bookingId]);
            $inFlight += $finished ? (int) ($pending[$bookingId] ?? 0) : (int) $amount - (int) ($processed[$bookingId] ?? 0);
        }

        $gap = $escrow - $provider - $revenue - $inFlight;

        return $gap === 0
            ? $this->row('Money adds up', 'ok', 'Held ' . $this->m($escrow) . ' = owed to providers ' . $this->m($provider) . ' + our income ' . $this->m($revenue) . ' + in flight ' . $this->m($inFlight) . '.', null)
            : $this->row('Money adds up', 'bad', 'The books are out by ' . $this->m($gap) . ' (held ' . $this->m($escrow) . ', owed ' . $this->m($provider) . ', income ' . $this->m($revenue) . ', in flight ' . $this->m($inFlight) . ').', 'Open Finance > Ledger and look at the entries of the most recent bookings; do not pay out until this is explained.');
    }

    private function everyPaymentBooked(): array
    {
        $payments = (int) DB::table('service_payments')->where('status', 'paid')->count();
        $booked = (int) LedgerEntry::where('entry_type', 'payment')->count();
        $refunds = (int) DB::table('service_refunds')->where('status', 'processed')->count();
        $refundEntries = (int) LedgerEntry::where('entry_type', 'refund')->count();
        $payouts = (int) DB::table('service_payouts')->where('status', 'paid')->count();
        $payoutEntries = (int) LedgerEntry::where('entry_type', 'payout')->where('account', Ledger::ESCROW)->count();

        $missing = [];
        $payments !== $booked && $missing[] = "payments {$payments} vs ledger {$booked}";
        $refunds !== $refundEntries && $missing[] = "refunds {$refunds} vs ledger {$refundEntries}";
        $payouts !== $payoutEntries && $missing[] = "payouts {$payouts} vs ledger {$payoutEntries}";

        return $missing === []
            ? $this->row('Every payment, refund and payout is in the ledger', 'ok', "{$payments} payments, {$refunds} refunds, {$payouts} payouts.", null)
            : $this->row('Every payment, refund and payout is in the ledger', 'bad', 'Mismatch: ' . implode('; ', $missing) . '.', 'Something was recorded without its ledger entry. Compare Finance > Payments / Refunds / Payouts with the Ledger tab.');
    }

    private function refundsWithinPayments(): array
    {
        $over = DB::table('service_bookings as b')->where('b.engine', 'marketplace')
            ->selectRaw('b.id, b.booking_number, (select coalesce(sum(amount_minor),0) from service_payments p where p.booking_id = b.id and p.status = \'paid\') as paid, (select coalesce(sum(amount_minor),0) from service_refunds r where r.booking_id = b.id and r.status != \'rejected\') as refunded')
            ->get()->filter(fn ($r) => (int) $r->refunded > (int) $r->paid);

        return $over->isEmpty()
            ? $this->row('No booking refunded more than it was paid', 'ok', 'Checked every booking.', null)
            : $this->row('No booking refunded more than it was paid', 'bad', $over->count() . ' booking(s) refunded more than was paid: ' . $over->pluck('booking_number')->take(5)->implode(', ') . '.', 'Open those bookings and check their refunds before sending anything else.');
    }

    private function failedRefunds(): array
    {
        $failed = (int) DB::table('service_refunds')->where('status', 'failed')->count();
        $stuck = (int) DB::table('service_refunds')->whereIn('status', ['approved', 'processing'])->where('updated_at', '<', now()->subDay())->count();

        if ($failed === 0 && $stuck === 0) {
            return $this->row('Refunds going through', 'ok', 'No failed or stuck refunds.', null);
        }

        return $this->row('Refunds going through', $failed ? 'bad' : 'warn', "{$failed} failed, {$stuck} waiting over a day. Customers are owed this money.", 'Finance > Refunds: send them again, or check the payment gateway dashboard.');
    }

    private function oldPayouts(): array
    {
        $old = (int) DB::table('service_payouts')->where('status', 'requested')->where('created_at', '<', now()->subDays(7))->count();

        return $old === 0
            ? $this->row('Payouts waiting', 'ok', 'Nothing has waited more than a week.', null)
            : $this->row('Payouts waiting', 'warn', "{$old} payout(s) have waited over a week.", 'Finance > Payouts: pay them or return the earnings with a reason.');
    }

    private function undeliveredEvents(): array
    {
        $failed = (int) DB::table('service_outbox_events')->where('status', 'failed')->count();
        $late = (int) DB::table('service_outbox_events')->where('status', 'pending')->where('available_at', '<', now()->subMinutes(10))->count();

        if ($failed === 0 && $late === 0) {
            return $this->row('Notifications being delivered', 'ok', 'Nothing is waiting or failed.', null);
        }

        return $this->row('Notifications being delivered', $late ? 'bad' : 'warn', "{$late} waiting over 10 minutes, {$failed} gave up after retries.", 'Check that the scheduler (service:tick) is running; failed events keep their error in the outbox table.');
    }

    private function bookingsNeedingAttention(): array
    {
        $n = (int) DB::table('service_bookings')->where('engine', 'marketplace')->where('needs_ops', true)->whereNotIn('status', ['cancelled', 'expired', 'failed', 'closed'])->count();

        return $this->row('Bookings needing a person', $n === 0 ? 'ok' : 'warn', $n === 0 ? 'None.' : "{$n} booking(s) are waiting in the Dispatch center.", $n ? 'Marketplace bookings > Dispatch center.' : null);
    }

    private function m(int $minor): string
    {
        return \App\Support\Currency::symbol() . number_format($minor / 100, \App\Models\AppSetting::currencyDecimals());
    }

    private function row(string $label, string $status, string $detail, ?string $fix): array
    {
        return compact('label', 'status', 'detail', 'fix');
    }
}
