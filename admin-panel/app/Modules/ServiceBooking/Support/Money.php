<?php

namespace App\Modules\ServiceBooking\Support;

/**
 * Money maths on whole minor units (paise), never on floats: 0.1 + 0.2 style errors cannot creep into a customer's
 * bill, and a booking's total always equals the sum of its lines.
 */
final class Money
{
    public static function toMinor(float|int|string|null $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function fromMinor(int $minor): float
    {
        return round($minor / 100, 2);
    }

    /** $percent of $minor (rate has up to 4 decimals), rounded half up to a whole minor unit. */
    public static function percent(int $minor, float|string $percent): int
    {
        $basis = (int) round(((float) $percent) * 10000); // 18.5 % -> 185000
        $num = $minor * $basis;

        return intdiv($num + ($num >= 0 ? 500000 : -500000), 1000000);
    }

    /** The tax contained in a tax-inclusive amount: amount * rate / (100 + rate). */
    public static function includedTax(int $inclusiveMinor, float|string $percent): int
    {
        $basis = (int) round(((float) $percent) * 10000);
        $num = $inclusiveMinor * $basis;
        $den = 1000000 + $basis;

        return intdiv(2 * $num + $den, 2 * $den);
    }
}
