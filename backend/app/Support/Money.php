<?php

namespace App\Support;

/**
 * JOD amounts are calculated in whole fils (1 JOD = 1000 fils) so that
 * additions and multiplications never suffer from floating-point errors.
 * Amounts leave the API as strings with 3 decimals, e.g. "18.000".
 */
final class Money
{
    public static function toFils(string|int|float|null $amount): int
    {
        return (int) round(((float) $amount) * 1000);
    }

    public static function format(int $fils): string
    {
        return number_format($fils / 1000, 3, '.', '');
    }
}
