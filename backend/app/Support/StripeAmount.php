<?php

namespace App\Support;

/**
 * The amount Stripe actually charges (approved 2026-12-04).
 *
 * Fiesta keeps every price, booking, commission and earning in Jordanian dinar (3 decimals, "fils").
 * The Stripe account cannot charge JOD, so the customer is charged in FIESTA_STRIPE_CURRENCY
 * (default USD) at a fixed rate FIESTA_STRIPE_RATE (default 1.41 USD per JOD — the dinar is pegged
 * to the dollar). Each booking is converted on its own and rounded to the cent, so the charge, the
 * check of the paid amount and any refund always use the very same numbers.
 */
final class StripeAmount
{
    /** Lower-case ISO code Stripe expects, e.g. "usd". */
    public static function currency(): string
    {
        return strtolower((string) config('fiesta.stripe_currency', 'usd'));
    }

    /** True when Stripe charges in dinar itself (no conversion). */
    public static function isDinar(): bool
    {
        return self::currency() === 'jod';
    }

    /** Fils → Stripe's smallest unit (cents for USD; fils if the account charges JOD). */
    public static function fromFils(int $fils): int
    {
        if (self::isDinar()) {
            return $fils;
        }

        return (int) round($fils * (float) config('fiesta.stripe_rate', 1.41) / 10);
    }

    /** "138.18" — the converted amount as a decimal string, for showing it to the customer. */
    public static function format(int $fils): string
    {
        $minor = self::fromFils($fils);

        return self::isDinar() ? Money::format($minor) : number_format($minor / 100, 2, '.', '');
    }
}
