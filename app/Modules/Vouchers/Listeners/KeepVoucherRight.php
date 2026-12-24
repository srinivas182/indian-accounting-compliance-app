<?php

declare(strict_types=1);

namespace App\Modules\Vouchers\Listeners;

use App\Modules\Companies\Models\Company;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Events\ExpenseSettled;
use App\Modules\Expenses\Models\Expense;
use App\Modules\History\History;
use App\Modules\Identity\Models\User;
use App\Modules\Settings\Settings;
use App\Modules\Vouchers\Models\Voucher;
use App\Support\India\FiscalYear;
use App\Support\Money\InWords;
use App\Support\Money\Rupees;
use App\Support\Numbers\NumberSeries;
use Illuminate\Support\Facades\DB;

/**
 * Makes a voucher when an approved payment has no bill, and ends it when a bill
 * arrives or the payment changes. An ended voucher keeps its number and stays in the records.
 */
final readonly class KeepVoucherRight
{
    public function __construct(private History $history, private Settings $settings) {}

    public function handle(ExpenseSettled $event): void
    {
        DB::transaction(function () use ($event): void {
            $expense = $event->expense->loadMissing('payee', 'category', 'adder');
            $live = Voucher::query()->where('expense_id', $expense->id)->whereNull('ended_at')->lockForUpdate()->first();
            $wanted = $this->isWanted($expense);
            $shows = $wanted ? $this->shows($expense) : null;

            if ($live !== null && $wanted && $live->shows == $shows) {
                return;
            }

            $live?->update(['ended_at' => now(), 'ended_why' => match (true) {
                $expense->cancelled_at !== null => 'cancelled',
                $expense->bill_id !== null => 'bill_arrived',
                default => 'changed',
            }]);

            if ($wanted) {
                $year = FiscalYear::of($expense->spent_on ?? now());
                $voucher = Voucher::create([
                    'expense_id' => $expense->id,
                    'number' => sprintf('V/%s/%04d', $year->short(), NumberSeries::next('voucher', $year)),
                    'dated' => $expense->spent_on,
                    'shows' => $shows,
                ]);
                $this->history->record('voucher.made', $voucher, after: ['name' => $expense->payee?->name, 'number' => $voucher->number, 'amount_paise' => $expense->amount_paise]);
            }
        });
    }

    private function isWanted(Expense $expense): bool
    {
        return $expense->status === ExpenseStatus::Approved && $expense->cancelled_at === null && $expense->paid_from !== PaidFrom::NotPaid
            && ($this->settings->on('voucher_always') || ($expense->bill_id === null && filled($expense->no_bill_reason)));
    }

    /** @return array<string, string|null> */
    private function shows(Expense $expense): array
    {
        $company = Company::query()->findOrFail($expense->company_id);
        $approver = $expense->decided_by === null ? null : User::query()->find($expense->decided_by)?->name;

        return [
            'company' => $company->name,
            'address' => $company->address,
            'gstin' => $company->gstin,
            'paid_to' => $expense->payee?->name,
            'for' => $expense->category?->name,
            'purpose' => $expense->purpose,
            'amount' => Rupees::format((int) $expense->amount_paise),
            'in_words' => InWords::rupees((int) $expense->amount_paise),
            'paid_how' => match ($expense->paid_how) {
                'upi' => 'UPI', 'card' => 'Card', 'bank' => 'Bank transfer', 'cash' => 'Cash', default => $expense->paid_from === PaidFrom::Advance ? 'Cash' : 'Not stated',
            },
            'reference' => $expense->reference,
            'paid_by' => $expense->adder->name.($expense->paid_from === PaidFrom::Own ? ', with own money' : ''),
            'why_no_bill' => $expense->no_bill_reason,
            'approved_by' => $approver ?? 'Within the limit set by the owner',
            'approved_on' => $expense->decided_at?->timezone('Asia/Kolkata')->format('j F Y'),
        ];
    }
}
