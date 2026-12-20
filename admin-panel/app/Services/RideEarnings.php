<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\RideBooking;
use App\Models\RideDriverSettlement;
use App\Models\RideDriverWithdrawal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The money side of a ride.
 *
 * When a ride completes, its fare is split into the platform's commission and the driver's earning:
 *  - a CASH ride: the driver already holds the fare, so the commission is a DUE the driver owes;
 *  - an ONLINE ride: the platform holds the fare, so the driver's earning is added to their balance.
 * The driver's withdrawable balance is online earnings minus cash dues. A withdrawal request locks the rides it covers;
 * admin pays it outside the app (bank / UPI) and marks it paid, which settles those rides.
 */
class RideEarnings
{
    public const DEFAULT_COMMISSION = 20.0;

    public static function defaultCommission(): float
    {
        return max(0.0, min(100.0, (float) AppSetting::getValue('ride_admin_commission_percent', self::DEFAULT_COMMISSION)));
    }

    /** 0 means "no limit". */
    public static function cashDueLimit(): float
    {
        return max(0.0, (float) AppSetting::getValue('ride_cash_due_limit', 0));
    }

    public static function minWithdrawal(): float
    {
        return max(0.0, (float) AppSetting::getValue('ride_min_withdrawal', 0));
    }

    public static function commissionPercentFor(RideBooking $booking): float
    {
        $own = $booking->vehicleType?->admin_commission_percent;

        return $own !== null ? max(0.0, min(100.0, (float) $own)) : self::defaultCommission();
    }

    /** Creates (once) the settlement for a completed ride. Online rides are only settled once they are paid. */
    public function settle(RideBooking $booking): ?RideDriverSettlement
    {
        if ($booking->status !== 'completed' || ! $booking->driver_id) {
            return null;
        }
        $existing = RideDriverSettlement::where('ride_booking_id', $booking->id)->first();
        if ($existing) {
            return $existing;
        }

        $isCash = $booking->payment_method === 'cash' || ! $booking->payment_method;
        if (! $isCash && $booking->payment_status !== 'paid') {
            return null; // the money has not reached the platform yet; settle again when it does
        }

        $fare = round((float) $booking->fare, 2);
        $percent = self::commissionPercentFor($booking->loadMissing('vehicleType'));
        $commission = round($fare * $percent / 100, 2);

        return RideDriverSettlement::create([
            'ride_booking_id' => $booking->id,
            'driver_id' => $booking->driver_id,
            'payment_method' => $isCash ? 'cash' : (string) $booking->payment_method,
            'gross_fare' => $fare,
            'commission_percent' => $percent,
            'admin_commission' => $commission,
            'driver_earning' => round($fare - $commission, 2),
            'cash_collected' => $isCash ? $fare : 0,
            'owed_to_platform' => $isCash ? $commission : 0,
            'status' => 'pending',
        ]);
    }

    /** @return array{earned: float, cash_due: float, balance: float, withdrawable: float, requested: float, paid_out: float, trips: int} */
    public function summary(int $driverId): array
    {
        $open = RideDriverSettlement::where('driver_id', $driverId)->where('status', 'pending')->get();
        $earned = round($open->where('payment_method', '!=', 'cash')->sum(fn ($s) => (float) $s->driver_earning), 2);
        $due = round($open->where('payment_method', 'cash')->sum(fn ($s) => (float) $s->owed_to_platform), 2);
        $requested = round((float) RideDriverWithdrawal::where('driver_id', $driverId)->where('status', 'pending')->sum('amount'), 2);
        $balance = round($earned - $due, 2);

        return [
            'earned' => $earned,
            'cash_due' => $due,
            'balance' => $balance,
            'withdrawable' => max(0.0, $balance),
            'requested' => $requested,
            'paid_out' => round((float) RideDriverWithdrawal::where('driver_id', $driverId)->where('status', 'paid')->sum('amount'), 2),
            'trips' => RideDriverSettlement::where('driver_id', $driverId)->count(),
        ];
    }

    /** True when the driver owes more cash commission than admin allows, so new rides pause until they settle. */
    public function blockedByCashDue(int $driverId): bool
    {
        $limit = self::cashDueLimit();
        if ($limit <= 0) {
            return false;
        }

        return $this->summary($driverId)['cash_due'] > $limit;
    }

    public function payoutAccount(User $driver): array
    {
        return array_filter([
            'account_holder_name' => $driver->account_holder_name,
            'bank_name' => $driver->bank_name,
            'account_number' => $driver->account_number,
            'ifsc_code' => $driver->ifsc_code,
            'upi_id' => $driver->upi_id,
        ], fn ($v) => filled($v));
    }

    /** The driver asks for their whole withdrawable balance. */
    public function requestWithdrawal(User $driver, ?string $note = null): RideDriverWithdrawal
    {
        return DB::transaction(function () use ($driver, $note) {
            if (RideDriverWithdrawal::where('driver_id', $driver->id)->where('status', 'pending')->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['withdrawal' => 'You already have a withdrawal waiting for approval.']);
            }
            $account = $this->payoutAccount($driver);
            $hasBank = ! empty($account['account_number']) && ! empty($account['ifsc_code']);
            if (! $hasBank && empty($account['upi_id'])) {
                throw ValidationException::withMessages(['payout_account' => 'Add a bank account or UPI ID before you withdraw.']);
            }

            $open = RideDriverSettlement::where('driver_id', $driver->id)->where('status', 'pending')->lockForUpdate()->get();
            $amount = round($open->sum(fn ($s) => $s->netEffect()), 2);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'There is nothing to withdraw yet. Cash commission you owe is taken off first.']);
            }
            if ($amount < self::minWithdrawal()) {
                throw ValidationException::withMessages(['amount' => 'The smallest withdrawal is ' . \App\Support\Currency::symbol() . number_format(self::minWithdrawal(), \App\Models\AppSetting::currencyDecimals()) . '.']);
            }

            $withdrawal = RideDriverWithdrawal::create([
                'driver_id' => $driver->id,
                'amount' => $amount,
                'status' => 'pending',
                'payout_account' => $account,
                'settlement_ids' => $open->pluck('id')->all(),
                'requested_note' => $note ? mb_substr($note, 0, 500) : null,
            ]);
            RideDriverSettlement::whereIn('id', $open->pluck('id'))->update(['status' => 'requested', 'withdrawal_id' => $withdrawal->id]);

            return $withdrawal;
        });
    }

    public function markPaid(RideDriverWithdrawal $withdrawal, User $admin, ?string $reference, ?string $note): RideDriverWithdrawal
    {
        return DB::transaction(function () use ($withdrawal, $admin, $reference, $note) {
            $w = RideDriverWithdrawal::whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();
            if ($w->status !== 'pending') {
                throw ValidationException::withMessages(['withdrawal' => 'This request has already been handled.']);
            }
            $w->update(['status' => 'paid', 'reference' => $reference, 'admin_note' => $note, 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'paid_at' => now()]);
            RideDriverSettlement::where('withdrawal_id', $w->id)->update(['status' => 'settled', 'settled_at' => now()]);

            return $w->fresh();
        });
    }

    public function reject(RideDriverWithdrawal $withdrawal, User $admin, ?string $note): RideDriverWithdrawal
    {
        return DB::transaction(function () use ($withdrawal, $admin, $note) {
            $w = RideDriverWithdrawal::whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();
            if ($w->status !== 'pending') {
                throw ValidationException::withMessages(['withdrawal' => 'This request has already been handled.']);
            }
            $w->update(['status' => 'rejected', 'admin_note' => $note, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            RideDriverSettlement::where('withdrawal_id', $w->id)->update(['status' => 'pending', 'withdrawal_id' => null]);

            return $w->fresh();
        });
    }

    /** Admin records that a driver handed over (or was charged) the cash commission, clearing the due. */
    public function markDueCollected(RideDriverSettlement $settlement, string $note = 'Cash commission collected'): RideDriverSettlement
    {
        if ($settlement->payment_method !== 'cash' || $settlement->status !== 'pending') {
            throw ValidationException::withMessages(['settlement' => 'Only an open cash ride can be marked collected.']);
        }
        $settlement->update(['status' => 'settled', 'settled_at' => now(), 'note' => $note]);

        return $settlement->fresh();
    }
}
