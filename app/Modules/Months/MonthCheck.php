<?php

declare(strict_types=1);

namespace App\Modules\Months;

use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\MoneyAccount;
use App\Modules\Bank\Models\Statement;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\Receipt;
use App\Modules\Questions\Models\Question;
use App\Modules\Salaries\Models\SalarySheet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Is a month complete? One list of checks, used by "Close the month", the pack and the reminders.
 *
 * @phpstan-type Check array{id: string, title: string, note: string, count: int, path: string}
 */
final class MonthCheck
{
    /** @return list<Check> a count of 0 means done */
    public function for(CarbonImmutable $month): array
    {
        $month = $month->startOfMonth();
        $days = [$month->toDateString(), $month->endOfMonth()->toDateString()];
        $at = $month->format('Y-m');
        $check = fn (string $id, string $title, string $done, string $todo, int $count, string $path): array => ['id' => $id, 'title' => $title, 'note' => $count === 0 ? $done : str_replace(':n', (string) $count, $count === 1 ? strtr($todo, [' are ' => ' is ', ' need ' => ' needs ', ' wait ' => ' waits ', 's|' => '']) : str_replace('|', '', $todo)), 'count' => $count, 'path' => $path];
        $drafts = Expense::query()->where('status', ExpenseStatus::Draft)->whereNull('cancelled_at')->where(fn (Builder $q) => $q->whereBetween('spent_on', $days)->orWhere(fn (Builder $q) => $q->whereNull('spent_on')->whereBetween('created_at', [$month, $month->endOfMonth()])))->count();
        $hasSalary = BankLine::query()->whereIn('category_id', Category::query()->where('code', 'salaries')->select('id'))->whereBetween('dated', $days)->exists();

        return array_values(array_filter([
            $check('statements', 'Bank and card statements', 'All days are covered', ':n accounts| need a statement up to the last day', $this->accountsWithoutStatement($month), '/bank'),
            $check('lines', 'Payments explained', 'Every line has an answer', ':n lines| need a bill or an answer', BankLine::query()->open()->whereBetween('dated', $days)->count(), '/bank'),
            $check('drafts', 'Bills finished', 'All bills are checked', ':n bills| are not finished', $drafts, '/bills'),
            $check('approvals', 'Approvals', 'Nothing waits', ':n expenses| wait for approval', Expense::query()->where('status', ExpenseStatus::Waiting)->whereNull('cancelled_at')->whereBetween('spent_on', $days)->count(), '/approvals'),
            $check('proof', 'Proof for each expense', 'Each has a bill or a voucher', ':n expenses| need a bill, or a reason why there is none', $this->withoutProof($days)->count(), "/expenses?month={$at}&show=no-proof"),
            $check('invoices', 'Invoices sent', 'No draft is left', ':n invoice drafts| are not finished', Invoice::query()->where('status', 'draft')->whereBetween('dated', $days)->count(), '/invoices'),
            $check('fira', 'Bank certificates (FIRA)', 'None is missing', ':n foreign payments| need a certificate', Receipt::query()->whereNull('cancelled_at')->whereNull('fira_id')->whereBetween('dated', $days)->whereIn('invoice_id', Invoice::query()->where('currency', '!=', 'INR')->select('id'))->count(), '/invoices'),
            $hasSalary ? $check('salary', 'Salary sheet', 'It is there', 'The salary sheet is missing', SalarySheet::query()->whereNull('removed_at')->whereBetween('month', [$month->subMonth()->toDateString(), $month->toDateString()])->exists() ? 0 : 1, '/salaries') : null,
            $check('questions', 'Questions', 'All are closed', ':n questions| are open', Question::query()->open()->whereBetween('month', $days)->count(), '/questions'),
        ]));
    }

    /**
     * @param  array{0: string, 1: string}  $days
     * @return Builder<Expense>
     */
    public function withoutProof(array $days): Builder
    {
        return Expense::query()->counted()->whereBetween('spent_on', $days)->whereNull('bill_id')->where(fn (Builder $q) => $q->whereNull('no_bill_reason')->orWhere('no_bill_reason', ''))->where('paid_from', '!=', PaidFrom::NotPaid);
    }

    private function accountsWithoutStatement(CarbonImmutable $month): int
    {
        $last = $month->endOfMonth();
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        // The last days of a quiet month may have no lines, so three days are fine.
        $upTo = $last->isAfter($today) ? $today->subDays(3) : $last->subDays(3);

        return MoneyAccount::query()->whereNull('closed_at')->get()->filter(fn (MoneyAccount $a): bool => Statement::query()->where('account_id', $a->id)->where('status', 'added')->whereDate('to_day', '>=', $upTo)->whereDate('from_day', '<=', $last)->doesntExist())->count();
    }
}
