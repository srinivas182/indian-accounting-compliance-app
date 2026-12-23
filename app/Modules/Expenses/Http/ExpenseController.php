<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Expenses\Actions\SaveExpense;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\Payee;
use App\Modules\Expenses\Support\CategoryGuesser;
use App\Modules\Expenses\Support\ExpenseView;
use App\Modules\Expenses\Support\TypedExpense;
use App\Modules\History\History;
use App\Support\Company\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final readonly class ExpenseController
{
    public function __construct(private CurrentMember $member, private ExpenseView $view, private CompanyContext $context) {}

    public function index(Request $request): Response
    {
        $month = $this->month($request->string('month')->toString());
        $search = $request->string('search')->trim()->toString();
        $query = Expense::query()->visible()->where('status', '!=', ExpenseStatus::Draft)->whereNull('cancelled_at')
            ->when($search !== '',
                fn ($q) => $q->where(fn ($q) => $q->whereLike('purpose', "%{$search}%")->orWhereLike('bill_number', "%{$search}%")
                    ->orWhereHas('payee', fn ($p) => $p->whereLike('name', "%{$search}%"))
                    ->orWhereHas('category', fn ($c) => $c->whereLike('name', "%{$search}%"))),
                fn ($q) => $q->whereBetween('spent_on', [$month->toDateString(), $month->endOfMonth()->toDateString()]),
            );

        return Inertia::render('expenses/index', [
            'month' => $month->format('Y-m'),
            'monthName' => $month->format('F Y'),
            'before' => $month->subMonth()->format('Y-m'),
            'after' => $month->isSameMonth(now('Asia/Kolkata')) ? null : $month->addMonth()->format('Y-m'),
            'search' => $search,
            'totalPaise' => (int) (clone $query)->where('status', ExpenseStatus::Approved)->sum('amount_paise'),
            'expenses' => $query->with('payee', 'category', 'adder')->orderByDesc('spent_on')->orderByDesc('created_at')->limit(500)->get()->map($this->view->line(...))->all(),
            'drafts' => Expense::query()->visible()->where('status', ExpenseStatus::Draft)->whereNull('cancelled_at')->count(),
        ]);
    }

    /** The form, also filled from one typed line. */
    public function create(Request $request, CategoryGuesser $guesser): Response
    {
        $line = $request->string('line')->limit(300, '')->toString();
        $typed = $line === '' ? null : TypedExpense::read($line, $guesser);

        return Inertia::render('expenses/form', [
            ...$this->choices($guesser),
            'line' => $line,
            'expense' => [
                'id' => null,
                'payee' => $typed->payee ?? '',
                'amountPaise' => $typed?->amountPaise,
                'spentOn' => now('Asia/Kolkata')->toDateString(),
                'categoryId' => $typed?->categoryId,
                'purpose' => $typed->purpose ?? '',
                'paidHow' => $typed?->paidHow,
                'paidFrom' => null,
                'gstPaise' => null,
                'billNumber' => '',
                'reference' => '',
                'noBillReason' => '',
            ],
        ]);
    }

    public function store(Request $request, SaveExpense $save): RedirectResponse
    {
        $expense = $save->handle(new Expense, $this->details($request));

        return to_route('expenses.show', [$this->context->requireCompanyId(), $expense->id])->with('done', 'Expense saved.')->with('undo', route('expenses.cancel', [$this->context->requireCompanyId(), $expense->id]));
    }

    public function show(string $company, string $id): Response
    {
        $expense = Expense::query()->visible()->with('payee', 'category', 'adder')->findOrFail($id);

        return Inertia::render('expenses/show', ['expense' => $this->view->full($expense), 'canEdit' => $this->mayEdit($expense)]);
    }

    public function edit(string $company, string $id, CategoryGuesser $guesser): Response
    {
        $expense = $this->editable($id);

        return Inertia::render('expenses/form', [...$this->choices($guesser), 'line' => '', 'expense' => $this->view->form($expense)]);
    }

    public function update(Request $request, string $company, string $id, SaveExpense $save): RedirectResponse
    {
        $expense = $save->handle($this->editable($id), $this->details($request));

        return to_route('expenses.show', [$company, $expense->id])->with('done', 'Saved.');
    }

    /** Cancelled, never deleted. It can come back. */
    public function cancel(string $company, string $id, History $history): RedirectResponse
    {
        $expense = $this->editable($id);
        $expense->update(['cancelled_at' => now()]);
        $history->record('expense.cancelled', $expense, after: ['name' => $expense->payee?->name, 'amount_paise' => $expense->amount_paise]);

        return to_route('expenses', $company)->with('done', 'Expense cancelled.')->with('undo', route('expenses.restore', [$company, $expense->id]));
    }

    public function restore(string $company, string $id, History $history): RedirectResponse
    {
        $expense = $this->editable($id);
        $expense->update(['cancelled_at' => null]);
        $history->record('expense.restored', $expense, after: ['name' => $expense->payee?->name, 'amount_paise' => $expense->amount_paise]);

        return to_route('expenses.show', [$company, $id])->with('done', 'The expense is back.');
    }

    private function mayEdit(Expense $expense): bool
    {
        return $this->member->may(Ability::AddExpenses) && ($this->member->may(Ability::SeeAllExpenses) || $expense->added_by === $this->member->userId());
    }

    private function editable(string $id): Expense
    {
        $expense = Expense::query()->visible()->with('payee', 'category')->findOrFail($id);
        abort_unless($this->mayEdit($expense), 403);

        return $expense;
    }

    /** @return array<string, mixed> */
    private function details(Request $request): array
    {
        $member = $this->member;

        return $request->validate([
            'payee' => ['required', 'string', 'max:160'],
            'amount_paise' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'gst_paise' => ['nullable', 'integer', 'min:0', 'lt:amount_paise'],
            'spent_on' => ['required', 'date_format:Y-m-d', 'after:2015-01-01', 'before_or_equal:'.now('Asia/Kolkata')->toDateString()],
            'category_id' => ['required', 'uuid', Rule::exists(Category::class, 'id')->where(fn ($q) => $member->may(Ability::SeeSalaries) ? $q : $q->where('is_private', false))],
            'paid_from' => ['required', Rule::enum(PaidFrom::class)],
            'paid_how' => ['nullable', Rule::in(['upi', 'card', 'cash', 'bank'])],
            'purpose' => ['nullable', 'string', 'max:300'],
            'reference' => ['nullable', 'string', 'max:60'],
            'bill_number' => ['nullable', 'string', 'max:60'],
            'no_bill_reason' => ['nullable', 'string', 'max:200'],
        ], [
            'payee.required' => 'Who was paid? Enter the shop or person.',
            'amount_paise.*' => 'Enter the amount.',
            'gst_paise.lt' => 'GST must be smaller than the amount.',
            'spent_on.before_or_equal' => 'The date cannot be in the future.',
            'spent_on.*' => 'Enter the date.',
            'category_id.*' => 'Choose what it was for.',
            'paid_from.*' => 'Choose how it was paid.',
        ]);
    }

    /** @return array<string, mixed> */
    private function choices(CategoryGuesser $guesser): array
    {
        return [
            'categories' => $guesser->choices($this->member->may(Ability::SeeSalaries))->map(fn (Category $c): array => $c->only('id', 'group', 'name'))->all(),
            'paidFrom' => array_map(fn (PaidFrom $p): array => ['value' => $p->value, 'label' => $p->label(), 'help' => $p->help()], PaidFrom::cases()),
            // Staff do not get the list of everyone the company pays.
            'payees' => $this->member->may(Ability::SeeAllExpenses) ? Payee::query()->orderBy('name')->limit(500)->pluck('name')->all() : [],
        ];
    }

    private function month(string $typed): CarbonImmutable
    {
        return preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $typed) === 1
            ? CarbonImmutable::parse("{$typed}-01")
            : CarbonImmutable::now('Asia/Kolkata')->startOfMonth();
    }
}
