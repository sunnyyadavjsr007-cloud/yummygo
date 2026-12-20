<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBooking\Finance\Ledger;
use App\Modules\ServiceBooking\Finance\PayoutService;
use App\Modules\ServiceBooking\Finance\RefundService;
use App\Modules\ServiceBooking\Finance\SettlementService;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\CommissionRule;
use App\Modules\ServiceBooking\Models\LedgerEntry;
use App\Modules\ServiceBooking\Models\ProviderEarning;
use App\Modules\ServiceBooking\Models\ProviderPayout;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServicePayment;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceRefund;
use App\Modules\ServiceBooking\Support\AdminAudit;
use App\Modules\ServiceBooking\Support\Money;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Admin: money. What came in, what went back, what is owed to providers, payouts and commission rules. */
class FinanceAdminController extends Controller
{
    public function __construct(private RefundService $refunds, private PayoutService $payouts, private SettlementService $settlement)
    {
    }

    /** Old links used ?tab=...; send them to the proper page. */
    private const LEGACY = ['payments' => 'finance.payments', 'refunds' => 'finance.refunds', 'payouts' => 'finance.payouts', 'earnings' => 'finance.earnings', 'ledger' => 'finance.ledger', 'commission' => 'finance.commission'];

    public function index(Request $request)
    {
        $tab = (string) $request->query('tab', '');
        if (isset(self::LEGACY[$tab])) {
            return redirect()->route('admin.service-panel.market.' . self::LEGACY[$tab], $request->except('tab'));
        }
        $owed = (int) LedgerEntry::where('account', Ledger::PROVIDER)->where('direction', 'credit')->sum('amount_minor') - (int) LedgerEntry::where('account', Ledger::PROVIDER)->where('direction', 'debit')->sum('amount_minor');

        return view('panels.service.market.finance', [
            'stats' => [
                'Paid in (online)' => Money::fromMinor((int) ServicePayment::where('status', 'paid')->sum('amount_minor')),
                'Refunded' => Money::fromMinor((int) ServiceRefund::where('status', 'processed')->sum('amount_minor')),
                'Money we hold' => Money::fromMinor(Ledger::balance(Ledger::ESCROW)),
                'Owed to providers' => Money::fromMinor($owed),
                'Our income (commission and fees)' => Money::fromMinor(Ledger::balance(Ledger::REVENUE)),
            ],
            'attention' => [
                'Refunds that failed' => ['n' => ServiceRefund::where('status', 'failed')->count(), 'route' => 'finance.refunds'],
                'Refunds being processed' => ['n' => ServiceRefund::whereIn('status', ['approved', 'processing'])->count(), 'route' => 'finance.refunds'],
                'Payouts waiting to be paid' => ['n' => ProviderPayout::where('status', 'requested')->count(), 'route' => 'finance.payouts'],
                'Payments awaiting the gateway' => ['n' => ServicePayment::where('status', 'pending')->where('expires_at', '>', now())->count(), 'route' => 'finance.payments'],
            ],
        ]);
    }

    public function payments(Request $request)
    {
        $rows = ServicePayment::with('booking:id,booking_number')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('booking'), fn ($q) => $q->where('booking_id', (int) $request->query('booking')))
            ->orderByDesc('id')->paginate(30)->withQueryString();

        return view('panels.service.market.finance-payments', ['rows' => $rows, 'status' => (string) $request->query('status', ''), 'statuses' => $this->statuses(ServicePayment::class)]);
    }

    public function refundsIndex(Request $request)
    {
        $rows = ServiceRefund::with('booking:id,booking_number')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderByRaw("case when status in ('failed','processing','approved') then 0 else 1 end")->orderByDesc('id')->paginate(30)->withQueryString();

        return view('panels.service.market.finance-refunds', ['rows' => $rows, 'status' => (string) $request->query('status', ''), 'statuses' => $this->statuses(ServiceRefund::class)]);
    }

    public function payoutsIndex(Request $request)
    {
        $rows = ProviderPayout::with('provider:id,display_name')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderByRaw("case when status = 'requested' then 0 else 1 end")->orderByDesc('id')->paginate(30)->withQueryString();

        return view('panels.service.market.finance-payouts', [
            'rows' => $rows, 'status' => (string) $request->query('status', ''), 'minimum' => Money::fromMinor($this->payouts->minimumMinor()),
            'waiting' => ProviderPayout::where('status', 'requested')->count(), 'waiting_amount' => Money::fromMinor((int) ProviderPayout::where('status', 'requested')->sum('amount_minor')),
        ]);
    }

    public function payoutShow(ProviderPayout $payout)
    {
        $payout->load('provider:id,display_name');
        $earnings = ProviderEarning::with('booking:id,booking_number')->where('payout_id', $payout->id)->orderBy('id')->get();

        return view('panels.service.market.finance-payout', ['payout' => $payout, 'earnings' => $earnings]);
    }

    public function earningsIndex(Request $request)
    {
        $rows = ProviderEarning::with(['provider:id,display_name', 'booking:id,booking_number'])
            ->when($request->filled('provider'), fn ($q) => $q->where('provider_id', (int) $request->query('provider')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderByDesc('id')->paginate(30)->withQueryString();

        return view('panels.service.market.finance-earnings', [
            'rows' => $rows, 'providers' => ServiceProvider::orderBy('display_name')->get(['id', 'display_name']),
            'f' => ['provider' => (string) $request->query('provider', ''), 'status' => (string) $request->query('status', '')],
            'statuses' => $this->statuses(ProviderEarning::class),
        ]);
    }

    public function ledger(Request $request)
    {
        $rows = LedgerEntry::when($request->filled('booking'), fn ($q) => $q->where('booking_id', (int) $request->query('booking')))
            ->when($request->filled('account'), fn ($q) => $q->where('account', $request->query('account')))
            ->orderByDesc('id')->paginate(40)->withQueryString();

        return view('panels.service.market.finance-ledger', ['rows' => $rows, 'booking' => (string) $request->query('booking', ''), 'account' => (string) $request->query('account', ''),
            'accounts' => [Ledger::ESCROW, Ledger::PROVIDER, Ledger::REVENUE]]);
    }

    public function commission()
    {
        return view('panels.service.market.finance-commission', [
            'rows' => CommissionRule::with(['provider:id,display_name', 'offering:id,name'])->orderByDesc('id')->get(),
            'default' => \App\Modules\ServiceBooking\Support\MarketplaceSettings::float('service_default_commission_percent'),
        ]);
    }

    public function ruleForm(?CommissionRule $rule = null)
    {
        return view('panels.service.market.finance-rule-form', [
            'rule' => $rule, 'providers' => ServiceProvider::orderBy('display_name')->get(['id', 'display_name']), 'services' => ServiceOffering::orderBy('name')->get(['id', 'name']),
            'default' => \App\Modules\ServiceBooking\Support\MarketplaceSettings::float('service_default_commission_percent'),
        ]);
    }

    public function retryRefund(ServiceRefund $refund): RedirectResponse
    {
        $this->refunds->process($refund);

        return back()->with('success', 'Refund sent again. Its status is shown in the list.');
    }

    /** An admin refunds some or all of a booking. The amount is capped at what is still refundable. */
    public function refund(Request $request, Booking $booking): RedirectResponse
    {
        $d = $request->validate(['amount' => ['required', 'numeric', 'min:0.01', 'max:10000000'], 'reason' => ['required', 'string', 'min:3', 'max:255']]);
        $refund = $this->refunds->request($booking, Money::toMinor($d['amount']), $d['reason'], 'admin', $request->user()->id);
        if (! $refund) {
            return back()->with('error', 'Nothing can be refunded: the booking has no online payment left to refund.');
        }
        AdminAudit::record('booking.refund', 'service_booking', $booking->id, null, ['refund_id' => $refund->id, 'amount' => Money::fromMinor((int) $refund->amount_minor)], $d['reason'], $request->user()->id);

        return back()->with('success', 'Refund of ' . number_format(Money::fromMinor((int) $refund->amount_minor), \App\Models\AppSetting::currencyDecimals()) . ' started (' . $refund->status->value . ').');
    }

    public function generatePayouts(Request $request): RedirectResponse
    {
        $n = $this->payouts->generateAll($request->user());

        return back()->with('success', $n ? "{$n} payout(s) created." : 'Nobody is owed the minimum payout yet (or their bank account is not verified).');
    }

    public function payoutPaid(Request $request, ProviderPayout $payout): RedirectResponse
    {
        $d = $request->validate(['reference' => ['required', 'string', 'min:3', 'max:120']]);

        return $this->run(function () use ($payout, $request, $d) {
            $this->payouts->markPaid($payout, $request->user(), $d['reference']);

            return 'Payout marked as paid.';
        });
    }

    public function payoutRelease(Request $request, ProviderPayout $payout): RedirectResponse
    {
        $d = $request->validate(['status' => ['required', 'in:failed,cancelled'], 'note' => ['required', 'string', 'min:3', 'max:255']]);

        return $this->run(function () use ($payout, $request, $d) {
            $this->payouts->release($payout, $request->user(), $d['status'], $d['note']);

            return 'The earnings are available again.';
        });
    }

    public function saveRule(Request $request, ?CommissionRule $rule = null): RedirectResponse
    {
        $d = $request->validate([
            'provider_id' => ['nullable', 'integer', 'exists:service_providers,id'], 'service_id' => ['nullable', 'integer', 'exists:service_catalog_items,id'],
            'percent' => ['required', 'numeric', 'min:0', 'max:100'], 'fixed' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:255'], 'is_active' => ['nullable', 'boolean'],
        ]);
        $attrs = ['provider_id' => $d['provider_id'] ?? null, 'service_id' => $d['service_id'] ?? null, 'percent' => $d['percent'], 'fixed_minor' => Money::toMinor($d['fixed'] ?? 0), 'note' => $d['note'] ?? null, 'is_active' => (bool) ($d['is_active'] ?? true)];
        $rule ? $rule->update($attrs) : ($rule = CommissionRule::create($attrs));
        AdminAudit::record('commission.saved', 'service_commission_rule', $rule->id, null, $attrs, null, $request->user()->id);

        return redirect()->route('admin.service-panel.market.finance.commission')->with('success', 'Commission rule saved. It applies to jobs completed from now on.');
    }

    public function deleteRule(Request $request, CommissionRule $rule): RedirectResponse
    {
        AdminAudit::record('commission.deleted', 'service_commission_rule', $rule->id, $rule->only(['provider_id', 'service_id', 'percent', 'fixed_minor']), null, null, $request->user()->id);
        $rule->delete();

        return redirect()->route('admin.service-panel.market.finance.commission')->with('success', 'Rule removed.');
    }

    /** The distinct statuses in use, as plain strings (some are enums), for a filter drop-down. */
    private function statuses(string $model): array
    {
        return $model::query()->distinct()->pluck('status')->map(fn ($s) => $s instanceof \BackedEnum ? $s->value : (string) $s)->unique()->values()->all();
    }

    private function run(callable $fn): RedirectResponse
    {
        try {
            return back()->with('success', $fn());
        } catch (RuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
