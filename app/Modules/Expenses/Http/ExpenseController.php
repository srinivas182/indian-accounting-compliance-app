<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http;

use App\Modules\Approvals\Approvers;
use App\Modules\Approvals\Models\Comment;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Expenses\Actions\CancelExpense;
use App\Modules\Expenses\Actions\SaveExpense;
use App\Modules\Expenses\Actions\SplitExpense;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Events\ExpenseSettled;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\Payee;
use App\Modules\Expenses\Support\CategoryGuesser;
use App\Modules\Expenses\Support\DuplicateFinder;
use App\Modules\Expenses\Support\ExpenseView;
use App\Modules\Expenses\Support\TypedExpense;
use App\Modules\History\History;
use App\Modules\Months\MonthCheck;
use App\Modules\Months\MonthIsClosed;
use App\Modules\Questions\QuestionView;
use App\Modules\StaffMoney\Models\PaybackItem;
use App\Support\Company\CompanyContext;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final readonly class ExpenseController
{
    public function __construct(private CurrentMember $member, private ExpenseView $view, private CompanyContext $context, private DuplicateFinder $duplicates, private Approvers $approvers) {}

    public function index(Request $request, MonthCheck $check): Response
    {
        $month = $this->month($request->string('month')->toString());
        $search = $request->string('search')->trim()->toString();
        $noProof = $request->string('show')->toString() === 'no-proof';
        $query = Expense::query()->visible()->when($noProof, fn ($q) => $q->whereIn('id', $check->withoutProof([$month->toDateString(), $month->endOfMonth()->toDateString()])->select('id')))->where('status', '!=', ExpenseStatus::Draft)->whereNull('cancelled_at')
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
            'noProof' => $noProof,
            'totalPaise' => (int) (clone $query)->where('status', ExpenseStatus::Approved)->sum('amount_paise'),
            'expenses' => $query->with('payee', 'category', 'adder', 'voucher')->orderByDesc('spent_on')->orderByDesc('created_at')->limit(500)->get()->map($this->view->line(...))->all(),
            'drafts' => $this->drafts()->count(),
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
                'dueOn' => '',
                'warnings' => [],
                'isDraft' => false,
                'bill' => null,
            ],
        ]);
    }

    public function store(Request $request, SaveExpense $save): RedirectResponse
    {
        $details = $this->details($request);
        $this->stopDuplicate($request, null, $details);
        $expense = $save->handle(new Expense, $details);

        return to_route('expenses.show', [$this->context->requireCompanyId(), $expense->id])->with('done', $expense->status === ExpenseStatus::Waiting ? 'Saved. The owner is asked to approve it.' : 'Expense saved.')->with('undo', route('expenses.cancel', [$this->context->requireCompanyId(), $expense->id]));
    }

    public function show(string $company, string $id, QuestionView $questions, CategoryGuesser $guesser): Response
    {
        $expense = Expense::query()->visible()->with('payee', 'category', 'adder', 'bill', 'voucher')->findOrFail($id);

        return Inertia::render('expenses/show', [
            'expense' => $this->view->full($expense),
            'canEdit' => $this->mayEdit($expense),
            'canDecide' => $this->approvers->may($this->member->get(), $expense),
            'categories' => $this->mayEdit($expense) ? $guesser->choices($this->member->may(Ability::SeeSalaries))->map(fn (Category $c): array => $c->only('id', 'group', 'name'))->all() : [],
            'parts' => $this->parts($expense),
            'comments' => Comment::about($expense),
            'questions' => $questions->about($expense),
        ]);
    }

    public function edit(string $company, string $id, CategoryGuesser $guesser): Response
    {
        $expense = $this->editable($id);

        return Inertia::render('expenses/form', [...$this->choices($guesser), 'line' => '', 'expense' => $this->view->form($expense)]);
    }

    public function update(Request $request, string $company, string $id, SaveExpense $save): RedirectResponse
    {
        $expense = $this->editable($id);
        $wasDraft = $expense->status === ExpenseStatus::Draft;
        $details = $this->details($request);
        $this->keepPaidBack($expense, $details);
        $this->stopDuplicate($request, $expense, $details);
        $save->handle($expense, $details);
        $next = $wasDraft ? $this->drafts()->oldest()->first() : null;

        return $next !== null
            ? to_route('expenses.edit', [$company, $next->id])->with('done', 'Saved. Here is the next bill.')
            : to_route('expenses.show', [$company, $expense->id])->with('done', 'Saved.');
    }

    public function cancel(string $company, string $id, CancelExpense $cancel): RedirectResponse
    {
        $expense = $this->editable($id);

        try {
            $cancel->handle($expense);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['amount_paise' => $e->getMessage()]);
        }

        return to_route('expenses', $company)->with('done', 'Expense cancelled.')->with('undo', route('expenses.restore', [$company, $expense->id]));
    }

    /** One bill for several things, such as pantry and stationery. */
    public function split(Request $request, string $company, string $id, SplitExpense $split): RedirectResponse
    {
        $seesAll = $this->member->may(Ability::SeeSalaries);
        $data = $request->validate([
            'parts' => ['required', 'array', 'min:2', 'max:10'], 'parts.*.amount_paise' => ['required', 'integer', 'min:1'],
            'parts.*.category_id' => ['required', 'uuid', Rule::exists(Category::class, 'id')->where(fn ($q) => $seesAll ? $q : $q->where('is_private', false))],
        ], ['parts.*.amount_paise.*' => 'Enter each amount.', 'parts.*.category_id.*' => 'Choose what each part was for.', 'parts.*' => 'Add at least two parts.']);

        try {
            $split->handle($this->editable($id), array_values($data['parts']));
        } catch (MonthIsClosed $e) {
            throw $e;
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['parts' => $e->getMessage()]);
        }

        return back()->with('done', 'Split into '.count($data['parts']).' parts.');
    }

    public function restore(string $company, string $id, History $history): RedirectResponse
    {
        $expense = $this->editable($id);
        $expense->update(['cancelled_at' => null]);
        ExpenseSettled::dispatch($expense);
        $history->record('expense.restored', $expense, after: ['name' => $expense->payee?->name, 'amount_paise' => $expense->amount_paise]);

        return to_route('expenses.show', [$company, $id])->with('done', 'The expense is back.');
    }

    /** @return Builder<Expense> */
    private function drafts(): Builder
    {
        return Expense::query()->visible()->where('status', ExpenseStatus::Draft)->whereNull('cancelled_at');
    }

    /**
     * The person sees why, and can still save it as a different bill.
     *
     * @param  array<string, mixed>  $details
     */
    private function stopDuplicate(Request $request, ?Expense $expense, array $details): void
    {
        if ($request->boolean('is_different')) {
            return;
        }

        $payee = Payee::query()->where('match_name', Payee::matchName((string) $details['payee']))->first();
        $duplicate = $this->duplicates->find($expense?->id, $expense?->bill_id, $payee?->id, (int) $details['amount_paise'], (string) $details['spent_on'], $details['bill_number'] ?? null);

        // Another person's expense stays private: only the reason is shown.
        if ($duplicate !== null) {
            throw ValidationException::withMessages(['duplicate' => $duplicate->why]);
        }
    }

    /** "There is no bill": the reason is saved, and a voucher is made. */
    public function noBill(Request $request, string $company, string $id, History $history): RedirectResponse
    {
        $data = $request->validate(['no_bill_reason' => ['required', 'string', 'max:200']], ['no_bill_reason.required' => 'Say why there is no bill.']);
        $expense = $this->editable($id);
        DB::transaction(function () use ($expense, $data, $history): void {
            $expense->update($data);
            $history->record('expense.no_bill', $expense, after: ['name' => $expense->payee?->name, 'amount_paise' => $expense->amount_paise, 'note' => $data['no_bill_reason']]);
            ExpenseSettled::dispatch($expense);
        });

        return back()->with('done', $expense->status === ExpenseStatus::Approved ? 'Voucher made.' : 'Saved. The voucher is made after approval.');
    }

    /**
     * Money that was paid back stays true to its expense. The pay-back must be cancelled first.
     *
     * @param  array<string, mixed>  $details
     */
    private function keepPaidBack(Expense $expense, array $details): void
    {
        $changes = $details['amount_paise'] !== $expense->amount_paise || $details['paid_from'] !== $expense->paid_from?->value;

        if ($changes && PaybackItem::isPaidBack($expense->id)) {
            throw ValidationException::withMessages(['amount_paise' => 'This was paid back already. Cancel the pay-back first.']);
        }
    }

    /** @return list<array{id: string, category: string|null, amountPaise: int|null}> the other parts of the same bill */
    private function parts(Expense $expense): array
    {
        $root = $expense->split_from ?? $expense->id;

        return array_values(Expense::query()->visible()->with('category')->whereNull('cancelled_at')->whereKeyNot($expense->id)->where(fn ($q) => $q->where('split_from', $root)->orWhere('id', $root))->get()
            ->map(fn (Expense $e): array => ['id' => $e->id, 'category' => $e->category?->name, 'amountPaise' => $e->amount_paise])->all());
    }

    private function mayEdit(Expense $expense): bool
    {
        return $this->member->may(Ability::AddExpenses) && ($this->member->may(Ability::SeeAllExpenses) || $expense->added_by === $this->member->userId());
    }

    private function editable(string $id): Expense
    {
        $expense = Expense::query()->visible()->with('payee', 'category', 'bill')->findOrFail($id);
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
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after:2015-01-01'],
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
