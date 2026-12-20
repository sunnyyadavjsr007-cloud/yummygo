<?php

namespace App\Modules\ServiceBooking\Finance;

use App\Modules\ServiceBooking\Models\LedgerEntry;

/**
 * The only way money movements are recorded. Entries are append-only and keyed, so the same event (a retried webhook,
 * a repeated tick) can never be booked twice.
 *
 * Accounts:  escrow   = money the platform holds on behalf of customers and providers
 *            provider = what the platform owes one provider (credit) or what the provider owes it (debit)
 *            revenue  = the platform's own income (commission, cancellation fees it keeps)
 */
final class Ledger
{
    public const ESCROW = 'escrow';
    public const PROVIDER = 'provider';
    public const REVENUE = 'revenue';

    public static function credit(string $key, string $account, int $amountMinor, string $type, ?int $bookingId = null, ?int $accountId = null, ?string $note = null, ?string $refType = null, ?int $refId = null): void
    {
        self::post($key, $account, 'credit', $amountMinor, $type, $bookingId, $accountId, $note, $refType, $refId);
    }

    public static function debit(string $key, string $account, int $amountMinor, string $type, ?int $bookingId = null, ?int $accountId = null, ?string $note = null, ?string $refType = null, ?int $refId = null): void
    {
        self::post($key, $account, 'debit', $amountMinor, $type, $bookingId, $accountId, $note, $refType, $refId);
    }

    /** Positive when the platform is owed / holds more than it has paid out. */
    public static function balance(string $account, ?int $accountId = null): int
    {
        $q = LedgerEntry::query()->where('account', $account)->when($accountId, fn ($q) => $q->where('account_id', $accountId));
        $credit = (int) (clone $q)->where('direction', 'credit')->sum('amount_minor');
        $debit = (int) (clone $q)->where('direction', 'debit')->sum('amount_minor');

        return $credit - $debit;
    }

    private static function post(string $key, string $account, string $direction, int $amountMinor, string $type, ?int $bookingId, ?int $accountId, ?string $note, ?string $refType, ?int $refId): void
    {
        if ($amountMinor === 0) {
            return; // nothing moved
        }
        // a negative amount is the opposite movement, so every row stores a positive number and a direction
        if ($amountMinor < 0) {
            $direction = $direction === 'credit' ? 'debit' : 'credit';
            $amountMinor = -$amountMinor;
        }
        LedgerEntry::query()->insertOrIgnore([
            'unique_key' => $key, 'booking_id' => $bookingId, 'account' => $account, 'account_id' => $accountId,
            'entry_type' => $type, 'direction' => $direction, 'amount_minor' => $amountMinor, 'currency' => \App\Support\Currency::code(),
            'ref_type' => $refType, 'ref_id' => $refId, 'note' => $note ? mb_substr($note, 0, 255) : null, 'created_at' => now(),
        ]);
    }
}
