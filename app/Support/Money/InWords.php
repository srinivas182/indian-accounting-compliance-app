<?php

declare(strict_types=1);

namespace App\Support\Money;

/** ₹1,05,030.50 becomes "Rupees One Lakh Five Thousand Thirty and Fifty Paise Only". */
final class InWords
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    public static function rupees(int $paise): string
    {
        $words = 'Rupees '.(self::number(intdiv($paise, 100)) ?: 'Zero');

        return $words.($paise % 100 > 0 ? ' and '.self::number($paise % 100).' Paise' : '').' Only';
    }

    public static function number(int $n): string
    {
        $words = match (true) {
            $n >= 10_000_000 => self::number(intdiv($n, 10_000_000)).' Crore '.self::number($n % 10_000_000),
            $n >= 100_000 => self::number(intdiv($n, 100_000)).' Lakh '.self::number($n % 100_000),
            $n >= 1_000 => self::number(intdiv($n, 1_000)).' Thousand '.self::number($n % 1_000),
            $n >= 100 => self::number(intdiv($n, 100)).' Hundred '.self::number($n % 100),
            $n >= 20 => self::TENS[intdiv($n, 10)].' '.self::ONES[$n % 10],
            default => self::ONES[$n],
        };

        return trim($words);
    }
}
