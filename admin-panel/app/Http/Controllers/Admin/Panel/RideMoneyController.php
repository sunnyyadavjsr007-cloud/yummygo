<?php

namespace App\Http\Controllers\Admin\Panel;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\RideDriverSettlement;
use App\Models\RideDriverWithdrawal;
use App\Services\RideEarnings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Ride & Parcel panel: what each ride earned, cash commission drivers owe, withdrawals, and the commission settings. */
class RideMoneyController extends Controller
{
    public function __construct(private readonly RideEarnings $earnings)
    {
    }

    public function earnings(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $method = (string) $request->query('method', '');

        $rows = RideDriverSettlement::query()
            ->with(['driver:id,name,phone', 'booking:id,ride_number'])
            ->when($status !== '', fn ($w) => $w->where('status', $status))
            ->when($method === 'cash', fn ($w) => $w->where('payment_method', 'cash'))
            ->when($method === 'online', fn ($w) => $w->where('payment_method', '!=', 'cash'))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->whereHas('driver', fn ($d) => $d->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))
                ->orWhereHas('booking', fn ($b) => $b->where('ride_number', 'like', "%{$q}%"))))
            ->latest()->paginate(25)->withQueryString();

        $open = RideDriverSettlement::where('status', 'pending');
        $kpi = [
            'commission' => (float) RideDriverSettlement::sum('admin_commission'),
            'driver_earning' => (float) RideDriverSettlement::sum('driver_earning'),
            'cash_due' => (float) (clone $open)->where('payment_method', 'cash')->sum('owed_to_platform'),
            'payable' => (float) (clone $open)->where('payment_method', '!=', 'cash')->sum('driver_earning'),
        ];

        return view('panels.ride.earnings', compact('rows', 'q', 'status', 'method', 'kpi'));
    }

    public function collected(RideDriverSettlement $settlement): RedirectResponse
    {
        try {
            $this->earnings->markDueCollected($settlement);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', 'Cash commission marked as collected.');
    }

    public function withdrawals(Request $request)
    {
        $status = (string) $request->query('status', '');
        $rows = RideDriverWithdrawal::query()->with('driver:id,name,phone')
            ->when($status !== '', fn ($w) => $w->where('status', $status))
            ->latest()->paginate(25)->withQueryString();
        $kpi = [
            'pending' => (float) RideDriverWithdrawal::where('status', 'pending')->sum('amount'),
            'pending_count' => RideDriverWithdrawal::where('status', 'pending')->count(),
            'paid' => (float) RideDriverWithdrawal::where('status', 'paid')->sum('amount'),
        ];

        return view('panels.ride.withdrawals', compact('rows', 'status', 'kpi'));
    }

    public function withdrawalShow(RideDriverWithdrawal $withdrawal)
    {
        $withdrawal->load(['driver', 'reviewer', 'settlements.booking']);

        return view('panels.ride.withdrawal-show', ['w' => $withdrawal, 'summary' => $this->earnings->summary($withdrawal->driver_id)]);
    }

    public function pay(Request $request, RideDriverWithdrawal $withdrawal): RedirectResponse
    {
        $v = $request->validate(['reference' => ['required', 'string', 'max:120'], 'admin_note' => ['nullable', 'string', 'max:500']]);
        try {
            $this->earnings->markPaid($withdrawal, $request->user(), $v['reference'], $v['admin_note'] ?? null);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('admin.ride-panel.withdrawals.show', $withdrawal)->with('success', 'Marked as paid.');
    }

    public function reject(Request $request, RideDriverWithdrawal $withdrawal): RedirectResponse
    {
        $v = $request->validate(['admin_note' => ['required', 'string', 'max:500']]);
        try {
            $this->earnings->reject($withdrawal, $request->user(), $v['admin_note']);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('admin.ride-panel.withdrawals.show', $withdrawal)->with('success', 'Request rejected. The rides are back in the driver balance.');
    }

    public function settings()
    {
        return view('panels.ride.money-settings', [
            'commission' => RideEarnings::defaultCommission(),
            'limit' => RideEarnings::cashDueLimit(),
            'min' => RideEarnings::minWithdrawal(),
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'ride_admin_commission_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'ride_cash_due_limit' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'ride_min_withdrawal' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
        ]);
        AppSetting::setValue('ride_admin_commission_percent', $v['ride_admin_commission_percent']);
        AppSetting::setValue('ride_cash_due_limit', $v['ride_cash_due_limit'] ?? 0);
        AppSetting::setValue('ride_min_withdrawal', $v['ride_min_withdrawal'] ?? 0);

        return back()->with('success', 'Commission settings saved.');
    }
}
