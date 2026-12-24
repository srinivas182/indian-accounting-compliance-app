<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Models\Expense;

/** The shapes the screens get. Amounts stay in paise. */
final class ExpenseView
{
    /** @return array<string, mixed> one line in a list */
    public function line(Expense $expense): array
    {
        return [
            'id' => $expense->id,
            'payee' => $expense->payee->name ?? 'Not known yet',
            'category' => $expense->category->name ?? 'Not chosen yet',
            'spentOn' => $expense->spent_on?->format('j M Y'),
            'amountPaise' => $expense->amount_paise,
            'status' => $expense->status->value,
            'addedBy' => $expense->adder->name,
            'hasBill' => $expense->bill_id !== null,
        ];
    }

    /** @return array<string, mixed> everything on the page of one expense */
    public function full(Expense $expense): array
    {
        return [
            ...$this->line($expense),
            'gstPaise' => $expense->gst_paise,
            'purpose' => $expense->purpose,
            'paidFrom' => $expense->paid_from?->label(),
            'paidHow' => match ($expense->paid_how) {
                'upi' => 'UPI', 'card' => 'Card', 'cash' => 'Cash', 'bank' => 'Bank transfer', default => null,
            },
            'reference' => $expense->reference,
            'billNumber' => $expense->bill_number,
            'noBillReason' => $expense->no_bill_reason,
            'bill' => $expense->bill?->only('name', 'mime'),
            'addedOn' => $expense->created_at->timezone('Asia/Kolkata')->format('j M Y, g:i a'),
            'cancelled' => $expense->cancelled_at !== null,
        ];
    }

    /** @return array<string, mixed> what the form needs */
    public function form(Expense $expense): array
    {
        return [
            'id' => $expense->id,
            'payee' => $expense->payee->name ?? '',
            'amountPaise' => $expense->amount_paise,
            'spentOn' => $expense->spent_on?->toDateString() ?? '',
            'categoryId' => $expense->category_id,
            'purpose' => $expense->purpose ?? '',
            'paidHow' => $expense->paid_how,
            'paidFrom' => $expense->paid_from?->value,
            'gstPaise' => $expense->gst_paise,
            'billNumber' => $expense->bill_number ?? '',
            'reference' => $expense->reference ?? '',
            'noBillReason' => $expense->no_bill_reason ?? '',
            'isDraft' => $expense->status === ExpenseStatus::Draft,
            'bill' => $expense->bill === null ? null : [
                ...$expense->bill->only('name', 'mime', 'reading'),
                'currency' => $expense->bill->billFacts()->isForeign() ? $expense->bill->billFacts()->currency : null,
                'noGstin' => $expense->bill->reading === 'done' && $expense->bill->billFacts()->sellerGstin !== null && $expense->bill->billFacts()->buyerGstin === null,
            ],
        ];
    }
}
