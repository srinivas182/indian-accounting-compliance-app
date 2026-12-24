<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Companies\Models\Company;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Models\Expense;
use App\Support\Company\CompanyContext;

/** The shapes the screens get. Amounts stay in paise. */
final readonly class ExpenseView
{
    /** ₹10,000. Checked 22 December 2026; the CA confirms it before launch. */
    private const CASH_A_DAY_PAISE = 1_000_000;

    public function __construct(private CompanyContext $context, private PaymentWarnings $warnings) {}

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
            'hasVoucher' => $expense->voucher !== null,
        ];
    }

    /** @return array<string, mixed> everything on the page of one expense */
    public function full(Expense $expense): array
    {
        return [
            ...$this->line($expense),
            'gstPaise' => $expense->gst_paise,
            'purpose' => $expense->purpose,
            'paidFrom' => $expense->paid_from === PaidFrom::Own ? $expense->adder->name."'s own money" : ($expense->paid_from === PaidFrom::Advance ? 'Cash given in advance' : $expense->paid_from?->label()),
            'paidHow' => match ($expense->paid_how) {
                'upi' => 'UPI', 'card' => 'Card', 'cash' => 'Cash', 'bank' => 'Bank transfer', default => null,
            },
            'reference' => $expense->reference,
            'billNumber' => $expense->bill_number,
            'noBillReason' => $expense->no_bill_reason,
            'bill' => $expense->bill?->only('name', 'mime'),
            'voucher' => $expense->voucher?->only('id', 'number'),
            'decidedOn' => $expense->decided_at?->timezone('Asia/Kolkata')->format('j M Y, g:i a'),
            'decisionNote' => $expense->decision_note,
            'warnings' => $expense->cancelled_at === null ? $this->warnings->for($expense) : [],
            'dueOn' => $expense->due_on?->format('j M Y'),
            'cashWarning' => $this->cashWarning($expense),
            'isOwnMoney' => $expense->paid_from === PaidFrom::Own,
            'addedOn' => $expense->created_at->timezone('Asia/Kolkata')->format('j M Y, g:i a'),
            'cancelled' => $expense->cancelled_at !== null,
        ];
    }

    /** Cash above the limit to one person in one day may not be allowed as an expense for tax. */
    private function cashWarning(Expense $expense): bool
    {
        return ($expense->paid_how === 'cash' || $expense->paid_from === PaidFrom::Advance) && $expense->payee_id !== null && $expense->spent_on !== null
            && Expense::query()->where('payee_id', $expense->payee_id)->whereDate('spent_on', $expense->spent_on)->whereNull('cancelled_at')
                ->where(fn ($q) => $q->where('paid_how', 'cash')->orWhere('paid_from', PaidFrom::Advance))->sum('amount_paise') > self::CASH_A_DAY_PAISE;
    }

    /** Only a company with a GST number can lose the credit. */
    private function weHaveGst(): bool
    {
        return Company::query()->whereKey($this->context->requireCompanyId())->whereNotNull('gstin')->exists();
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
            'dueOn' => $expense->due_on?->toDateString() ?? '',
            'warnings' => $this->warnings->for($expense),
            'isDraft' => $expense->status === ExpenseStatus::Draft,
            'bill' => $expense->bill === null ? null : [
                ...$expense->bill->only('name', 'mime', 'reading'),
                'currency' => $expense->bill->billFacts()->isForeign() ? $expense->bill->billFacts()->currency : null,
                'noGstin' => $this->weHaveGst() && $expense->bill->reading === 'done' && $expense->bill->billFacts()->sellerGstin !== null && $expense->bill->billFacts()->buyerGstin === null,
            ],
        ];
    }
}
