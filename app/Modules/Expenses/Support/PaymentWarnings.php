<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Models\Expense;
use App\Support\Money\Rupees;

/** Small signs of a mistake or of fraud, shown before money goes out. */
final class PaymentWarnings
{
    /** @return list<string> */
    public function for(Expense $expense): array
    {
        // The money went out already. A warning would come too late.
        if ($expense->status === ExpenseStatus::Approved && $expense->paid_from !== PaidFrom::NotPaid) {
            return [];
        }

        $warnings = [];
        $payee = $expense->payee;
        $facts = $expense->bill?->billFacts();

        if ($payee !== null && $facts?->payToHash !== null && $payee->pay_to_hash !== null && $facts->payToHash !== $payee->pay_to_hash) {
            $warnings[] = "The bank account on this bill ends in {$facts->payToLast4}. Before it was {$payee->pay_to_last4}. Call {$payee->name} on a number you know before you pay.";
        }

        $usual = $this->usual($expense);

        if ($usual !== null && $expense->amount_paise > $usual * 2) {
            $warnings[] = 'This is much more than usual. '.($payee->name ?? 'This shop').' is usually about '.Rupees::format(intdiv($usual, 100) * 100).'.';
        }

        return $warnings;
    }

    /** The middle one of the last payments. One odd bill does not move it. Null with fewer than three. */
    private function usual(Expense $expense): ?int
    {
        if ($expense->payee_id === null || $expense->amount_paise === null) {
            return null;
        }

        /** @var list<int> $amounts */
        $amounts = Expense::query()->counted()->where('payee_id', $expense->payee_id)->whereKeyNot($expense->id)->latest('spent_on')->limit(9)->pluck('amount_paise')->map(fn (mixed $p): int => (int) $p)->sort()->values()->all();

        return count($amounts) < 3 ? null : $amounts[intdiv(count($amounts), 2)];
    }
}
