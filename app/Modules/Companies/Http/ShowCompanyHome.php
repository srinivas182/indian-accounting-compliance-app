<?php

declare(strict_types=1);

namespace App\Modules\Companies\Http;

use App\Modules\Bank\Models\BankLine;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Companies\Support\SetupProgress;
use App\Modules\Dashboard\Cash;
use App\Modules\Dashboard\Profit;
use App\Modules\Dashboard\Risks;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Support\Receivables;
use App\Modules\Review\FinancialIq;
use App\Modules\StaffMoney\Balance;
use App\Support\Company\CompanyContext;
use App\Support\India\FiscalYear;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The first page. Each person gets only the parts they may see. */
final readonly class ShowCompanyHome
{
    public function __construct(private CompanyContext $context, private CurrentMember $member) {}

    public function __invoke(SetupProgress $progress, Risks $risks, Profit $profit, Cash $cash, FinancialIq $iq): Response|RedirectResponse
    {
        $company = Company::query()->findOrFail($this->context->requireCompanyId());

        if ($company->setup_step !== null && $this->member->may(Ability::ManageCompany)) {
            return to_route($company->setup_step === 3 ? 'setup.people' : 'setup.sells', $company->id);
        }

        $setup = $this->member->may(Ability::ManageCompany) ? $progress->for($company) : null;
        $hasData = Expense::query()->counted()->exists() || Invoice::query()->final()->exists() || BankLine::query()->exists();

        return Inertia::render('company-home', [
            // Ready steps make place for real numbers.
            'setup' => $setup !== null && array_any($setup, fn (array $s): bool => ! $s['done']) ? $setup : null,
            'risks' => $this->member->may(Ability::SeeInvoices) ? $risks->all() : [],
            'iq' => $hasData && $this->member->may(Ability::SeeProfit) ? array_intersect_key($iq->for(CarbonImmutable::parse(now('Asia/Kolkata')->format('Y-m-01'))->subMonth()), ['score' => 1, 'words' => 1]) : null,
            'profit' => $hasData && $this->member->may(Ability::SeeProfit) ? $this->profit($profit, $cash) : null,
            'toGet' => $this->member->may(Ability::SeeInvoices) ? $this->toGet() : null,
            'toPay' => $this->member->may(Ability::PayPeople) ? $this->toPay() : null,
            'mine' => $this->member->may(Ability::AddExpenses) && ! $this->member->may(Ability::SeeAllExpenses) ? $this->mine() : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function profit(Profit $profit, Cash $cash): array
    {
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $year = FiscalYear::of($today);
        $month = $profit->of($today->startOfMonth(), $today);

        return [
            'year' => $profit->of($year->first(), $today)['profit'],
            'yearPeriod' => "y{$year->starts}",
            // The same number of days, so a new month does not look like a bad one.
            'sameDaysBefore' => $profit->of($today->startOfMonth()->subMonth(), $today->startOfMonth()->subMonth()->addDays(min($today->day, $today->startOfMonth()->subMonth()->daysInMonth) - 1))['profit'],
            'month' => $month['profit'],
            'monthPeriod' => $today->format('Y-m'),
            'monthName' => $today->format('F'),
            'costs' => array_slice($month['costRows'], 0, 5),
            'costTotal' => $month['cost'],
            'months' => $profit->months(6),
            'cash' => $cash->now(),
            'unexplained' => $cash->unexplained($year->first(), $today),
        ];
    }

    /** @return array{paise: int, count: int, latePaise: int} */
    private function toGet(): array
    {
        $open = Receivables::open();

        return ['paise' => array_sum(array_column($open, 'leftPaise')), 'count' => count($open), 'latePaise' => array_sum(array_map(fn (array $o): int => $o['lateDays'] > 0 ? $o['leftPaise'] : 0, $open))];
    }

    /** @return array{paise: int, count: int, latePaise: int} */
    private function toPay(): array
    {
        $bills = Expense::query()->visible()->where('paid_from', PaidFrom::NotPaid)->where('status', ExpenseStatus::Approved)->whereNull('cancelled_at')->get(['id', 'amount_paise', 'due_on']);
        $today = now('Asia/Kolkata')->toDateString();

        return ['paise' => (int) $bills->sum('amount_paise'), 'count' => $bills->count(), 'latePaise' => (int) $bills->filter(fn (Expense $e): bool => $e->due_on !== null && $e->due_on->toDateString() < $today)->sum('amount_paise')];
    }

    /** @return array{duePaise: int, waiting: int, drafts: int} */
    private function mine(): array
    {
        $own = Expense::query()->where('added_by', $this->member->userId())->whereNull('cancelled_at');

        return ['duePaise' => Balance::of($this->member->userId())->duePaise(), 'waiting' => (clone $own)->where('status', ExpenseStatus::Waiting)->count(), 'drafts' => (clone $own)->where('status', ExpenseStatus::Draft)->count()];
    }
}
