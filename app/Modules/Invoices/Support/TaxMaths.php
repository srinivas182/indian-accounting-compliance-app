<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Support;

use App\Modules\Invoices\Enums\Supply;
use App\Support\Money\Money;

/** Works out each line in whole paise. The totals are the sums of the lines, so the paper always adds up. */
final class TaxMaths
{
    /** @return array{net: int, cgst: int, sgst: int, igst: int} */
    public static function line(Supply $supply, int $quantityThousandths, int $rate, int $gstRateHundredths): array
    {
        $net = Money::share($rate, $quantityThousandths, 1_000);
        $tax = fn (int $rateHundredths): int => Money::share($net, $rateHundredths, 10_000);

        return match (true) {
            ! $supply->hasTax() => ['net' => $net, 'cgst' => 0, 'sgst' => 0, 'igst' => 0],
            // Both halves are always the same amount.
            $supply === Supply::SameState => ['net' => $net, 'cgst' => $half = Money::share($net, $gstRateHundredths, 20_000), 'sgst' => $half, 'igst' => 0],
            default => ['net' => $net, 'cgst' => 0, 'sgst' => 0, 'igst' => $tax($gstRateHundredths)],
        };
    }
}
