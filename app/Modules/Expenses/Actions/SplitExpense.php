<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Bank\Models\BankMatch;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Events\ExpenseSettled;
use App\Modules\Expenses\Models\Expense;
use App\Modules\History\History;
use App\Modules\StaffMoney\Models\PaybackItem;
use App\Support\Money\Money;
use App\Support\Money\Rupees;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Makes several entries from one bill. Together they are exactly the bill, also the GST, to the last paisa. */
final readonly class SplitExpense
{
    public function __construct(private History $history) {}

    /**
     * @param  list<array{amount_paise: int, category_id: string}>  $parts
     *
     * @throws DomainException with words that can be shown to the person
     */
    public function handle(Expense $expense, array $parts): void
    {
        DB::transaction(function () use ($expense, $parts): void {
            $expense = Expense::query()->with('payee')->lockForUpdate()->findOrFail($expense->id);
            $total = (int) $expense->amount_paise;
            $sum = array_sum(array_column($parts, 'amount_paise'));

            match (true) {
                ! in_array($expense->status, [ExpenseStatus::Approved, ExpenseStatus::Waiting], true) || $expense->cancelled_at !== null => throw new DomainException('Finish this expense first.'),
                $sum !== $total => throw new DomainException('The parts are '.Rupees::format((int) $sum).' together. The bill is '.Rupees::format($total).'.'),
                PaybackItem::isPaidBack($expense->id) => throw new DomainException('This was paid back already. Cancel the pay-back first.'),
                BankMatch::live('Expense')->where('subject_id', $expense->id)->exists() => throw new DomainException('This is matched with the bank. Undo the match, split it, and then choose all parts for the payment.'),
                default => null,
            };

            $gst = $expense->gst_paise;
            $given = 0;
            $entries = [];

            foreach ($parts as $n => $part) {
                $isLast = $n === count($parts) - 1;
                $share = $gst === null ? null : ($isLast ? $gst - $given : Money::share($gst, $part['amount_paise'], $total));
                $given += (int) $share;
                $entry = $n === 0 ? $expense : $expense->replicate(['id', 'created_at', 'updated_at']);
                $entry->fill(['amount_paise' => $part['amount_paise'], 'category_id' => $part['category_id'], 'gst_paise' => $share === 0 ? null : $share, 'split_from' => $n === 0 ? $expense->split_from : ($expense->split_from ?? $expense->id)]);
                $entry->save();
                $entries[] = $entry;
            }

            $this->history->record('expense.split', $expense, after: ['name' => $expense->payee?->name, 'amount_paise' => $total, 'parts' => count($parts)]);
            array_map(fn (Expense $e) => ExpenseSettled::dispatch($e->unsetRelations()), $entries);
        });
    }
}
