<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Events\ExpenseSettled;
use App\Modules\Expenses\Models\Expense;
use App\Modules\History\History;
use App\Modules\StaffMoney\Models\PaybackItem;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Cancelled, never deleted. It can come back. */
final readonly class CancelExpense
{
    public function __construct(private History $history) {}

    /** @throws DomainException when the money was paid back already */
    public function handle(Expense $expense): void
    {
        if (PaybackItem::isPaidBack($expense->id)) {
            throw new DomainException('This was paid back already. Cancel the pay-back first.');
        }

        DB::transaction(function () use ($expense): void {
            $expense->update(['cancelled_at' => now()]);
            ExpenseSettled::dispatch($expense);
            $this->history->record('expense.cancelled', $expense, after: ['name' => $expense->payee?->name, 'amount_paise' => $expense->amount_paise]);
        });
    }
}
