<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RideDriverSettlement;
use App\Models\RideDriverWithdrawal;
use App\Services\RideEarnings;
use App\Support\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A ride driver's earnings, what they owe in cash commission, and withdrawals. */
class DriverRideEarningsController extends Controller
{
    public function __construct(private readonly RideEarnings $earnings)
    {
    }

    public function show(Request $request): JsonResponse
    {
        $driver = $request->user();
        $summary = $this->earnings->summary($driver->id);
        $today = now()->startOfDay();
        $week = now()->startOfWeek();
        $sum = fn ($from) => round((float) RideDriverSettlement::where('driver_id', $driver->id)->where('created_at', '>=', $from)->sum('driver_earning'), 2);
        $limit = RideEarnings::cashDueLimit();

        return response()->json(['success' => true, 'data' => [
            'currency_symbol' => Currency::symbol(),
            'summary' => $summary + [
                'today_earning' => $sum($today),
                'week_earning' => $sum($week),
                'cash_due_limit' => $limit,
                'blocked' => $limit > 0 && $summary['cash_due'] > $limit,
                'min_withdrawal' => RideEarnings::minWithdrawal(),
            ],
            'payout_account' => $this->masked($this->earnings->payoutAccount($driver)),
            'trips' => RideDriverSettlement::with('booking:id,ride_number,pickup_address,drop_address')
                ->where('driver_id', $driver->id)->latest()->limit(30)->get()->map(fn ($s) => [
                    'id' => $s->id,
                    'ride_number' => $s->booking?->ride_number,
                    'pickup' => $s->booking?->pickup_address,
                    'drop' => $s->booking?->drop_address,
                    'payment_method' => $s->payment_method,
                    'fare' => (float) $s->gross_fare,
                    'commission' => (float) $s->admin_commission,
                    'earning' => (float) $s->driver_earning,
                    'cash_due' => (float) $s->owed_to_platform,
                    'status' => $s->status,
                    'at' => $s->created_at?->toIso8601String(),
                ]),
            'withdrawals' => RideDriverWithdrawal::where('driver_id', $driver->id)->latest()->limit(15)->get()->map(fn ($w) => [
                'id' => $w->id,
                'amount' => (float) $w->amount,
                'status' => $w->status,
                'admin_note' => $w->admin_note,
                'reference' => $w->reference,
                'requested_at' => $w->created_at?->toIso8601String(),
                'paid_at' => $w->paid_at?->toIso8601String(),
            ]),
        ]]);
    }

    public function withdraw(Request $request): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $w = $this->earnings->requestWithdrawal($request->user(), $data['note'] ?? null);

        return response()->json(['success' => true, 'message' => 'Withdrawal requested. Admin will pay it to your account.', 'data' => ['id' => $w->id, 'amount' => (float) $w->amount, 'status' => $w->status]]);
    }

    public function savePayoutAccount(Request $request): JsonResponse
    {
        $data = $request->validate([
            'account_holder_name' => ['nullable', 'string', 'max:120'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'account_number' => ['nullable', 'string', 'regex:/^[0-9A-Za-z\- ]{6,34}$/'],
            'ifsc_code' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{4,15}$/'],
            'upi_id' => ['nullable', 'string', 'regex:/^[\w.\-]{2,}@[A-Za-z]{2,}$/'],
        ], [
            'account_number.regex' => 'Enter a valid account number.',
            'ifsc_code.regex' => 'Enter a valid IFSC code.',
            'upi_id.regex' => 'Enter a valid UPI ID, like name@bank.',
        ]);
        $hasBank = ! empty($data['account_number']) && ! empty($data['ifsc_code']);
        if (! $hasBank && empty($data['upi_id'])) {
            return response()->json(['success' => false, 'message' => 'Give a bank account number with its IFSC, or a UPI ID.', 'errors' => ['payout_account' => ['Give a bank account number with its IFSC, or a UPI ID.']]], 422);
        }
        $data['ifsc_code'] = isset($data['ifsc_code']) ? strtoupper($data['ifsc_code']) : null;
        $request->user()->update($data);

        return response()->json(['success' => true, 'message' => 'Payout account saved.', 'data' => $this->masked($this->earnings->payoutAccount($request->user()->fresh()))]);
    }

    private function masked(array $acc): array
    {
        if (! empty($acc['account_number'])) {
            $acc['account_number'] = str_repeat('•', max(0, strlen($acc['account_number']) - 4)) . substr($acc['account_number'], -4);
        }

        return $acc;
    }
}
