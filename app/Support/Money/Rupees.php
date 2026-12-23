<?php

declare(strict_types=1);

namespace App\Support\Money;

/** Money is a whole number of paise everywhere. This only writes it for people. */
final class Rupees
{
    /** ₹17,55,030 or −₹372.50 */
    public static function format(int $paise): string
    {
        return ($paise < 0 ? '−' : '').'₹'.self::plain(abs($paise));
    }

    /** 17,55,030 or 372.50, without the sign of the rupee */
    public static function plain(int $paise, bool $alwaysPaise = false): string
    {
        $rupees = (string) intdiv(abs($paise), 100);
        $rest = abs($paise) % 100;
        $last = substr($rupees, -3);
        $first = substr($rupees, 0, -3);
        $grouped = $first === '' ? $last : preg_replace('/\B(?=(\d{2})+$)/', ',', $first).','.$last;

        return ($paise < 0 ? '−' : '').$grouped.($rest > 0 || $alwaysPaise ? sprintf('.%02d', $rest) : '');
    }
}
