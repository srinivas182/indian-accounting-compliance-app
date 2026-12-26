<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Models\Expense;

/**
 * Cash above this to one person in one day is usually not allowed as an expense for tax.
 * Everything paid to that person on the day is added up, so two smaller vouchers do not help.
 * Income-tax Act 2025, section 36(4). Checked 26 December 2026; the CA confirms it before launch.
 */
final class CashADay
{
    public const MOST_PAISE = 1_000_000;

    public static function isTooMuch(Expense $expense): bool
    {
        return ($expense->paid_how === 'cash' || $expense->paid_from === PaidFrom::Advance) && $expense->payee_id !== null && $expense->spent_on !== null
            && self::paid($expense->payee_id, $expense->spent_on->toDateString()) > self::MOST_PAISE;
    }

    /** Cash that this person or shop got on this day. */
    public static function paid(string $payeeId, string $day): int
    {
        return (int) Expense::query()->where('payee_id', $payeeId)->whereDate('spent_on', $day)->whereNull('cancelled_at')
            ->where(fn ($q) => $q->where('paid_how', 'cash')->orWhere('paid_from', PaidFrom::Advance))->sum('amount_paise');
    }
}
