<?php

declare(strict_types=1);

namespace App\Modules\StaffMoney;

use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Models\Expense;
use App\Modules\StaffMoney\Models\Advance;
use App\Modules\StaffMoney\Models\Payback;
use App\Modules\StaffMoney\Models\PaybackItem;

/** What the company and one person owe each other. Worked out from the entries each time, never stored. */
final readonly class Balance
{
    /** @param list<array{expense: Expense, left: int}> $open oldest first */
    private function __construct(public array $open, public int $owedPaise, public int $advanceLeftPaise) {}

    public static function of(string $userId): self
    {
        $live = Payback::query()->select('id')->whereNull('cancelled_at');
        $paid = PaybackItem::query()->whereIn('payback_id', $live)->selectRaw('expense_id, sum(amount_paise) as paid')->groupBy('expense_id')->toBase()->pluck('paid', 'expense_id');
        $open = [];

        foreach (Expense::query()->counted()->where('added_by', $userId)->where('paid_from', PaidFrom::Own)->with('payee', 'category')->orderBy('spent_on')->orderBy('id')->get() as $expense) {
            $left = (int) $expense->amount_paise - (int) ($paid[$expense->id] ?? 0);

            if ($left > 0) {
                $open[] = ['expense' => $expense, 'left' => $left];
            }
        }

        $given = (int) Advance::query()->where('user_id', $userId)->whereNull('cancelled_at')->sum('amount_paise');
        // Spending that was not approved is still the person's to return.
        $spent = (int) Expense::query()->where('added_by', $userId)->where('paid_from', PaidFrom::Advance)->where('status', ExpenseStatus::Approved)->whereNull('cancelled_at')->sum('amount_paise');
        $used = (int) Payback::query()->where('user_id', $userId)->whereNull('cancelled_at')->sum('from_advance_paise');

        return new self($open, array_sum(array_column($open, 'left')), $given - $spent - $used);
    }

    /** Positive: the company pays. Negative: the person holds the company's money. */
    public function duePaise(): int
    {
        return $this->owedPaise - $this->advanceLeftPaise;
    }
}
