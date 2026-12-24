<?php

declare(strict_types=1);

namespace App\Modules\Bank\Http;

use App\Modules\Bank\Actions\ExplainLine;
use App\Modules\Bank\Actions\LinkLine;
use App\Modules\Bank\Enums\Means;
use App\Modules\Bank\LineView;
use App\Modules\Bank\Matching\Matcher;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\BankMatch;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Documents\Actions\StoreDocument;
use App\Modules\Documents\Jobs\ReadBill;
use App\Modules\Expenses\Actions\SaveExpense;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Support\CategoryGuesser;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Questions\QuestionView;
use App\Support\Company\CompanyContext;
use App\Support\Money\Money;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** One bank line at a time: one question, a few large answers, then the next line. */
final readonly class LineController
{
    public function __construct(private CompanyContext $context, private CurrentMember $member, private LinkLine $link, private LineView $view) {}

    public function show(string $company, string $id, CategoryGuesser $guesser, QuestionView $questions): Response
    {
        $line = $this->line($id);
        $maybe = $line->maybe === null ? null : $this->view->thing($line->maybe['type'], $line->maybe['id']);
        $isOpen = $line->state === 'open' || $line->matches->isEmpty();

        return Inertia::render('bank/line', [
            'line' => [...$this->view->line($line), 'isIn' => $line->isIn(), 'reference' => $line->reference, 'party' => $line->party === null ? '' : Str::title($line->party), 'categoryId' => $line->category_id, 'means' => $line->means?->value],
            'maybe' => $maybe === null ? null : [...$maybe, 'why' => $line->maybe['why'] ?? '', 'tdsPaise' => $line->maybe['tds_paise'] ?? 0],
            'matched' => $this->view->matched($line),
            'questions' => $questions->about($line),
            'left' => BankLine::query()->open()->count(),
            'bills' => ! $isOpen || $line->isIn() ? [] : $this->bills($line),
            'invoices' => ! $isOpen || ! $line->isIn() ? [] : $this->invoices(),
            'refunds' => ! $isOpen || ! $line->isIn() ? [] : $this->paidBefore($line),
            'staff' => ! $isOpen || $line->isIn() ? [] : Membership::query()->with('user')->where('company_id', $company)->whereNull('ended_at')->where('role', '!=', Role::Ca)->get()->map(fn (Membership $m): array => ['value' => $m->user_id, 'label' => $m->user->name])->all(),
            'categories' => $guesser->choices($this->member->may(Ability::SeeSalaries))->map(fn (Category $c): array => $c->only('id', 'group', 'name', 'kind', 'code'))->all(),
            'means' => array_map(fn (Means $m): array => ['value' => $m->value, 'label' => $m->label()], $line->isIn() ? Means::forMoneyIn() : [Means::Transfer, Means::Loan, Means::Owner]),
        ]);
    }

    public function yes(Request $request, string $company, string $id): RedirectResponse
    {
        $line = $this->line($id);
        $maybe = $line->maybe ?? abort(404);
        $this->explainErrors(fn () => $this->link->handle($line, $maybe['type'], [$maybe['id']], $this->context->userId(), $maybe['tds_paise'] ?? 0));

        return $this->next($company, $line, 'Matched.');
    }

    public function no(string $company, string $id, Matcher $matcher): RedirectResponse
    {
        $line = $this->line($id);
        abort_if($line->maybe === null, 404);
        $line->update(['said_no' => array_values(array_unique([...($line->said_no ?? []), $line->maybe['id']])), 'maybe' => null]);
        $matcher->run($line);

        return to_route('bank.line', [$company, $id]);
    }

    /** The person chose what it belongs to. */
    public function link(Request $request, string $company, string $id): RedirectResponse
    {
        $line = $this->line($id);
        $data = $request->validate([
            'type' => ['required', Rule::in(['Expense', 'Invoice', 'Refund', 'Cash'])], 'ids' => ['required', 'array', 'min:1', 'max:50'], 'ids.*' => ['uuid'],
            'tds_paise' => ['nullable', 'integer', 'min:0'],
        ], ['ids.*' => 'Choose at least one.']);

        if ($data['type'] === 'Cash' && ! Membership::query()->where('company_id', $company)->where('user_id', $data['ids'][0])->whereNull('ended_at')->exists()) {
            throw ValidationException::withMessages(['line' => 'Choose the person who has the cash.']);
        }

        $this->explainErrors(fn () => $this->link->handle($line, $data['type'], array_values(array_unique($data['ids'])), $this->context->userId(), $data['tds_paise'] ?? 0));

        return $this->next($company, $line, 'Matched.');
    }

    public function explain(Request $request, string $company, string $id, ExplainLine $explain): RedirectResponse
    {
        $line = $this->line($id);
        $member = $this->member;
        $data = $request->validate([
            'means' => ['required', Rule::enum(Means::class)],
            'category_id' => ['nullable', 'required_if:means,cost', 'uuid', Rule::exists(Category::class, 'id')->where(fn ($q) => $member->may(Ability::SeeSalaries) ? $q : $q->where('is_private', false))],
            'no_bill' => ['boolean'],
        ], ['means.*' => 'Choose what it is.', 'category_id.*' => 'Choose what it was for.']);
        $others = 0;
        $this->explainErrors(function () use ($explain, $line, $data, &$others): void {
            $others = $explain->handle($line, Means::from($data['means']), $data['category_id'] ?? null, (string) $this->context->userId(), (bool) ($data['no_bill'] ?? false));
        });
        $line->refresh();
        $words = $others > 0 ? "Saved. Also used for {$others} more like this." : 'Saved. We remember it for next time.';

        return $line->state === 'done' ? $this->next($company, $line, $words) : to_route('bank.line', [$company, $id])->with('done', $words);
    }

    /** Makes the expense for this payment, with its bill, with a voucher, or with the bill to come. */
    public function expense(Request $request, string $company, string $id, SaveExpense $save, StoreDocument $store): RedirectResponse
    {
        $line = $this->line($id);
        abort_if($line->isIn(), 404);
        $data = $request->validate([
            'payee' => ['required', 'string', 'max:160'],
            'category_id' => ['required', 'uuid', Rule::exists(Category::class, 'id')],
            'no_bill_reason' => ['nullable', 'string', 'max:200'],
            'file' => ['nullable', 'file', 'mimetypes:'.implode(',', array_keys(StoreDocument::TYPES)), 'max:'.config('documents.max_kilobytes')],
        ], ['payee.required' => 'Who was paid?', 'category_id.*' => 'Choose what it was for.', 'file.*' => 'Send a photo or a PDF, up to 15 MB.']);

        $this->explainErrors(fn () => DB::transaction(function () use ($line, $data, $request, $save, $store, $company): void {
            $expense = new Expense;
            $expense->came_from = 'bank';
            $file = $request->file('file');

            if ($file instanceof UploadedFile) {
                $bill = $store->upload($file);
                $expense->bill_id = $bill->id;
                ReadBill::dispatch($company, $bill->id)->afterCommit();
            }

            $expense = $save->handle($expense, [
                'payee' => $data['payee'], 'category_id' => $data['category_id'], 'amount_paise' => $line->size(), 'spent_on' => $line->dated->toDateString(),
                'paid_from' => 'company', 'paid_how' => $line->account->isCard() ? 'card' : (str_contains(strtolower($line->words), 'upi') ? 'upi' : 'bank'),
                'reference' => $line->reference === null ? null : mb_substr($line->reference, 0, 60), 'no_bill_reason' => $data['no_bill_reason'] ?? null,
            ]);

            // Saving may have matched it already.
            if (! BankMatch::live('Expense')->where('subject_id', $expense->id)->exists()) {
                $this->link->handle($line, 'Expense', [$expense->id], $this->context->userId());
            }
        }));

        return $this->next($company, $line, match (true) {
            $request->hasFile('file') => 'Bill added and matched.',
            filled($data['no_bill_reason'] ?? null) => 'Matched. The voucher is made.',
            default => 'Matched. The bill is still missing.',
        });
    }

    public function undo(string $company, string $id): RedirectResponse
    {
        $line = $this->line($id);
        abort_if($line->matches->isEmpty(), 404);
        $this->link->undo($line, $this->context->userId());

        return to_route('bank.line', [$company, $id])->with('done', 'The match is undone.');
    }

    private function line(string $id): BankLine
    {
        $line = BankLine::query()->with('account', 'category', 'matches')->findOrFail($id);
        abort_if($this->view->isHidden($line), 404);

        return $line;
    }

    private function next(string $company, BankLine $line, string $words): RedirectResponse
    {
        $next = BankLine::query()->open()->whereKeyNot($line->id)->orderByRaw('(maybe is null)')->orderBy('dated')->first();
        $undo = $line->matches()->exists() ? route('bank.undo', [$company, $line->id]) : null;
        $go = $next === null ? to_route('bank', $company)->with('done', "{$words} That was the last one.") : to_route('bank.line', [$company, $next->id])->with('done', $words);

        return $undo === null ? $go : $go->with('undo', $undo);
    }

    /** @throws ValidationException */
    private function explainErrors(callable $work): void
    {
        try {
            $work();
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['line' => $e->getMessage()]);
        }
    }

    /** @return list<array<string, mixed>> bills that are not matched yet, the closest first */
    private function bills(BankLine $line): array
    {
        return array_values(Expense::query()->visible()->with('payee')->whereNull('cancelled_at')->whereIn('status', [ExpenseStatus::Approved, ExpenseStatus::Waiting])->whereIn('paid_from', ['company', 'not_paid', 'own'])
            ->where('amount_paise', '<=', $line->size())->whereBetween('spent_on', [$line->dated->copy()->subDays(180)->toDateString(), $line->dated->copy()->addDays(10)->toDateString()])
            ->whereNotIn('id', BankMatch::live('Expense')->select('subject_id'))->get()
            ->sortBy(fn (Expense $e): array => [$e->amount_paise === $line->size() ? 0 : 1, abs((int) $line->dated->diffInDays($e->spent_on))])->take(40)
            ->map(fn (Expense $e): array => ['id' => $e->id, 'title' => $e->payee->name ?? 'Bill', 'note' => implode(', ', array_filter([$e->spent_on?->format('j M Y'), $e->bill_number, $e->paid_from?->value === 'own' ? 'own money' : null])), 'paise' => $e->amount_paise])->all());
    }

    /** @return list<array<string, mixed>> */
    private function invoices(): array
    {
        return array_values(Invoice::query()->final()->where('kind', 'invoice')->with('customer')->orderByDesc('dated')->limit(200)->get()
            ->map(fn (Invoice $i): array => ['id' => $i->id, 'title' => "{$i->number}, {$i->customer->name}", 'left' => $i->leftToPay(), 'leftWords' => Money::format($i->leftToPay(), $i->currency), 'currency' => $i->currency])
            ->filter(fn (array $i): bool => $i['left'] > 0)->all());
    }

    /** @return list<array<string, mixed>> payments this money may be a refund of */
    private function paidBefore(BankLine $line): array
    {
        return array_values(BankLine::query()->with('category')->where('amount_paise', '<=', -$line->size())->whereDate('dated', '<=', $line->dated)->whereDate('dated', '>=', $line->dated->copy()->subDays(180))
            ->orderByRaw('(party is distinct from ?)', [$line->party])->orderByDesc('dated')->limit(20)->get()->reject($this->view->isHidden(...))
            ->map(fn (BankLine $l): array => ['id' => $l->id, 'title' => $l->party === null ? Str::limit($l->words, 40) : Str::title($l->party), 'note' => $l->dated->format('j M Y'), 'paise' => $l->size()])->all());
    }
}
