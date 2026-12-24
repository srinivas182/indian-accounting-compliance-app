<?php

declare(strict_types=1);

namespace App\Support\Money;

/** Writes an amount in its own currency. Rupees use lakh commas, others use thousand commas. */
final class Money
{
    public const SIGNS = ['INR' => '₹', 'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'AUD' => 'A$', 'CAD' => 'C$', 'SGD' => 'S$', 'AED' => 'AED '];

    public static function format(int $minor, string $currency): string
    {
        return $currency === 'INR'
            ? Rupees::format($minor)
            : ($minor < 0 ? '−' : '').(self::SIGNS[$currency] ?? $currency.' ').number_format(intdiv(abs($minor), 100)).sprintf('.%02d', abs($minor) % 100);
    }

    /** Whole numbers only: no float ever touches money. Half goes up. */
    public static function share(int $amount, int $times, int $over): int
    {
        $sign = ($amount < 0) !== ($times < 0) ? -1 : 1;

        return $sign * intdiv(abs($amount) * abs($times) * 2 + $over, $over * 2);
    }
}
