<?php

namespace App\Support;

use App\Models\AppSetting;

/**
 * The platform currency, exactly as the admin set it in Settings > Payment (symbol, code, decimals).
 * Every panel that prints or charges money reads it from here, so there is one source of truth.
 */
class Currency
{
    public static function symbol(): string
    {
        return AppSetting::sanitizedCurrencySymbol();
    }

    /** ISO 4217 code used when opening a payment with a gateway. */
    public static function code(): string
    {
        $code = strtoupper(trim((string) AppSetting::getValue('currency_code', 'INR')));

        return preg_match('/^[A-Z]{3}$/', $code) ? $code : 'INR';
    }

    public static function decimals(): int
    {
        return AppSetting::currencyDecimals();
    }

    /** 1234.5 -> "₹1,234.50" in the admin's symbol and decimals. */
    public static function format(float|int|string|null $amount): string
    {
        return self::symbol() . number_format((float) $amount, self::decimals());
    }

    /** What apps need to format money themselves. */
    public static function descriptor(): array
    {
        return ['code' => self::code(), 'symbol' => self::symbol(), 'decimals' => self::decimals()];
    }
}
