<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Events;

use App\Modules\Expenses\Models\Expense;
use Illuminate\Foundation\Events\Dispatchable;

/** An expense was approved, or an approved one changed. Runs in the same transaction. */
final readonly class ExpenseSettled
{
    use Dispatchable;

    public function __construct(public Expense $expense) {}
}
