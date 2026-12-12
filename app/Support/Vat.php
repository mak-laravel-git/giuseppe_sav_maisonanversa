<?php

namespace App\Support;

use App\Models\SiteSetting;

/**
 * Prices in the shop include VAT. This works out how much of a price is VAT, at
 * the one rate the admin sets in the site settings. Amounts are handled in cents
 * and rounded half up, so the lines of an order add up to its VAT.
 */
final class Vat
{
    /** The rate in force now, in percent, e.g. "21.00". */
    public static function currentRate(): string
    {
        return number_format((float) (SiteSetting::current()->vat_rate ?? 21), 2, '.', '');
    }

    /** The VAT inside a gross amount, in cents. */
    public static function includedInCents(int $grossCents, string $rate): int
    {
        if ($grossCents <= 0 || bccomp($rate, '0', 4) <= 0) {
            return 0;
        }

        $share = bcdiv(bcmul((string) $grossCents, $rate, 6), bcadd('100', $rate, 6), 6);

        return (int) bcadd($share, '0.5', 0);
    }

    /** The VAT inside `quantity` units at a gross unit price, as "12.34". */
    public static function forLine(string $unitAmount, int $quantity, string $rate): string
    {
        $cents = self::includedInCents(Money::toCents($unitAmount) * max(0, $quantity), $rate);

        return number_format($cents / 100, 2, '.', '');
    }
}
