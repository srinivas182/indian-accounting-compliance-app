<?php

declare(strict_types=1);

namespace App\Modules\Bank\Listeners;

use App\Modules\Bank\Actions\LinkLine;
use App\Modules\Bank\Matching\Matcher;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\BankMatch;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Events\ExpenseSettled;

/** A bill that arrives after the statement finds its payment by itself. A cancelled or changed one lets its payment go. */
final readonly class MatchNewEntry
{
    public function __construct(private Matcher $matcher, private LinkLine $link) {}

    public function handle(ExpenseSettled $event): void
    {
        $expense = $event->expense;
        $match = BankMatch::live('Expense')->where('subject_id', $expense->id)->first();

        if ($match !== null) {
            // A rejected expense stays matched: the money did leave the bank.
            if ($expense->cancelled_at !== null || $match->amount_paise !== $expense->amount_paise) {
                $this->link->undo(BankLine::query()->findOrFail($match->bank_line_id), null);
            }

            return;
        }

        if ($expense->cancelled_at === null && $expense->status !== ExpenseStatus::Rejected && $expense->amount_paise !== null) {
            $this->matcher->sameAmount($expense->amount_paise);
        }
    }
}
