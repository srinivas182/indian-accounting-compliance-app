<?php

declare(strict_types=1);

namespace App\Modules\Bank\Http;

use App\Modules\Bank\Actions\AddStatement;
use App\Modules\Bank\Actions\RemoveStatement;
use App\Modules\Bank\Jobs\AddLargeStatement;
use App\Modules\Bank\LineView;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\MoneyAccount;
use App\Modules\Bank\Models\Statement;
use App\Modules\Bank\Reading\StatementFile;
use App\Modules\Bank\Reading\StatementRow;
use App\Modules\Documents\Actions\StoreDocument;
use App\Modules\Expenses\Models\Category;
use App\Modules\History\History;
use App\Support\Company\CompanyContext;
use App\Support\Money\Rupees;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

final readonly class BankController
{
    /** More than this is sorted in the background. */
    private const MANY_LINES = 300;

    public function __construct(private CompanyContext $context, private StatementFile $file, private LineView $view) {}

    public function index(Request $request): Response
    {
        $accounts = MoneyAccount::query()->whereNull('closed_at')->orderBy('created_at')->get();
        $accountId = $accounts->firstWhere('id', $request->string('account')->toString())?->id;
        $open = BankLine::query()->open()->when($accountId, fn ($q) => $q->where('account_id', $accountId));
        $openCount = (clone $open)->count();
        $show = $request->string('show')->toString() === 'all' || $openCount === 0 ? 'all' : 'todo';
        $month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $request->string('month')->toString()) === 1
            ? CarbonImmutable::parse($request->string('month')->toString().'-01')
            : CarbonImmutable::parse((string) (BankLine::query()->when($accountId, fn ($q) => $q->where('account_id', $accountId))->max('dated') ?? now('Asia/Kolkata')->toDateString()))->startOfMonth();

        $lines = ($show === 'todo' ? $open->orderBy('dated') : BankLine::query()->when($accountId, fn ($q) => $q->where('account_id', $accountId))->whereBetween('dated', [$month->toDateString(), $month->endOfMonth()->toDateString()])->orderByDesc('dated')->orderByDesc('position'))
            ->with('account', 'category', 'matches')->limit(600)->get();

        return Inertia::render('bank/index', [
            'accounts' => $accounts->map(function (MoneyAccount $a): array {
                $last = Statement::query()->where('account_id', $a->id)->where('status', 'added')->orderByDesc('to_day')->first();

                return ['id' => $a->id, 'name' => $a->name, 'kind' => $a->kind, 'last4' => $a->last4, 'upTo' => $last?->to_day?->format('j M Y'), 'balancePaise' => $last?->closing_paise, 'adds' => $last?->balances];
            })->all(),
            'adding' => Statement::query()->with('account')->where('status', 'adding')->get()->map(fn (Statement $s): string => $s->account->name)->all(),
            'cardMissing' => $this->cardMissing(),
            'account' => $accountId,
            'show' => $show,
            'openCount' => $openCount,
            'month' => $month->format('Y-m'),
            'monthName' => $month->format('F Y'),
            'before' => $month->subMonth()->format('Y-m'),
            'after' => $month->addMonth()->isAfter(now()) ? null : $month->addMonth()->format('Y-m'),
            'lines' => $lines->map($this->view->line(...))->all(),
            'statements' => Statement::query()->with('account')->where('status', 'added')->when($accountId, fn ($q) => $q->where('account_id', $accountId))->latest()->limit(6)->get()
                ->map(fn (Statement $s): array => ['id' => $s->id, 'account' => $s->account->name, 'from' => $s->from_day?->format('j M'), 'to' => $s->to_day?->format('j M Y'), 'lines' => $s->new_lines, 'balances' => $s->balances])->all(),
        ]);
    }

    /** The bank paid a card, but no card statement shows what was bought. In rupees. */
    private function cardMissing(): int
    {
        return -(int) BankLine::query()->whereIn('category_id', Category::query()->where('code', 'card_payment')->select('id'))->whereDoesntHave('matches')->where('dated', '>', now()->subMonths(3))->sum('amount_paise');
    }

    public function addAccount(Request $request, History $history): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['bank', 'card'])],
            'name' => ['required', 'string', 'max:80', Rule::unique(MoneyAccount::class, 'name')->where('company_id', $this->context->requireCompanyId())],
            'last4' => ['nullable', 'digits:4'],
        ], ['kind.*' => 'Choose bank account or credit card.', 'name.required' => 'Enter a name, such as HDFC current account.', 'name.unique' => 'You already have one with this name.', 'last4.digits' => 'Only the last 4 digits. Never the full number.']);
        $account = MoneyAccount::create($data);
        $history->record('account.added', $account, after: ['name' => $account->name]);

        return back()->with('done', "{$account->name} added. Now add its statement.");
    }

    /** Stores the file and shows what was read. Nothing is added yet. */
    public function upload(Request $request, string $company, StoreDocument $store): RedirectResponse
    {
        $data = $request->validate([
            'account_id' => ['required', 'uuid', Rule::exists(MoneyAccount::class, 'id')],
            'file' => ['required', 'file', 'max:'.config('documents.max_kilobytes')],
        ], ['file.*' => 'Choose the statement file. The limit is 15 MB.', 'account_id.*' => 'Choose the account.']);
        /** @var UploadedFile $file */
        $file = $data['file'];

        try {
            $document = $store->statement($file);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $statement = Statement::create(['account_id' => $data['account_id'], 'document_id' => $document->id, 'added_by' => $this->context->userId()]);

        return to_route('bank.statement', [$company, $statement->id]);
    }

    public function check(string $company, string $id): Response
    {
        $statement = Statement::query()->with('account', 'document')->where('status', 'checking')->findOrFail($id);
        $read = $this->file->read($statement);
        $sum = fn (int $sign): int => array_sum(array_map(fn (StatementRow $r): int => $r->amountPaise * $sign > 0 ? abs($r->amountPaise) : 0, $read->rows));
        $previous = $this->previous($statement);
        $problems = $read->problems;

        // A gap between two files means that days are missing.
        if ($read->isReadable() && $previous?->to_day !== null && $previous->closing_paise !== null && $read->openingPaise() !== null
            && $read->rows[0]->dated > $previous->to_day->toDateString() && $previous->closing_paise !== $read->openingPaise()) {
            $problems[] = 'Your last statement ended on '.$previous->to_day->format('j F').' with another balance. Some days in between may be missing.';
        }

        return Inertia::render('bank/check', [
            'isCard' => $statement->account->isCard(),
            'statement' => ['id' => $statement->id, 'account' => $statement->account->name, 'file' => $statement->document->name],
            'readable' => $read->isReadable(),
            'problems' => $problems,
            'balances' => $read->balances,
            'summary' => $read->isReadable() ? [
                'from' => CarbonImmutable::parse($read->rows[0]->dated)->format('j M Y'), 'to' => CarbonImmutable::parse($read->rows[count($read->rows) - 1]->dated)->format('j M Y'),
                'lines' => count($read->rows), 'inPaise' => $sum(1), 'outPaise' => $sum(-1), 'openingPaise' => $read->openingPaise(), 'closingPaise' => $read->closingPaise(),
            ] : null,
            'first' => array_map(fn (StatementRow $r): array => ['dated' => CarbonImmutable::parse($r->dated)->format('j M Y'), 'words' => $r->words, 'amountPaise' => $r->amountPaise], array_slice($read->rows, 0, 5)),
            'sample' => $read->sample,
        ]);
    }

    /** The person shows which column is which. It is remembered for this account. */
    public function columns(Request $request, string $company, string $id): RedirectResponse
    {
        $column = ['nullable', 'integer', 'min:0', 'max:25'];
        $data = $request->validate(['date' => ['required', ...array_slice($column, 1)], 'words' => ['required', ...array_slice($column, 1)], 'out' => ['nullable', 'required_without:amount', ...array_slice($column, 1)], 'in' => ['nullable', 'required_with:out', ...array_slice($column, 1)], 'amount' => $column, 'sign' => $column, 'balance' => $column, 'reference' => $column], [
            'date.*' => 'Choose the date column.', 'words.*' => 'Choose the details column.', 'out.*' => 'Choose the columns for money out and money in, or one amount column.', 'in.*' => 'Choose the column for money in.',
        ]);
        Statement::query()->with('account')->where('status', 'checking')->findOrFail($id)->account->update(['columns' => [...array_fill_keys(['date', 'words', 'reference', 'out', 'in', 'amount', 'sign', 'balance'], null), ...$data]]);

        return back();
    }

    public function add(Request $request, string $company, string $id, AddStatement $add): RedirectResponse
    {
        $data = $request->validate(['closing_paise' => ['nullable', 'integer', 'between:-1000000000000,1000000000000'], 'anyway' => ['boolean']]);
        $statement = Statement::query()->with('account', 'document')->findOrFail($id);
        $read = $this->file->read($statement);
        $closing = $data['closing_paise'] ?? null;
        $previous = $this->previous($statement);

        // A file without balances, usually a card, is checked against the amount printed on the statement.
        if ($closing !== null && $previous?->closing_paise !== null && ! ($data['anyway'] ?? false)) {
            $expected = $previous->closing_paise + array_sum(array_map(fn (StatementRow $r): int => $r->amountPaise, $read->rows));

            if ($expected !== $closing) {
                throw ValidationException::withMessages(['closing_paise' => 'With these lines it should be '.Rupees::format(abs($expected)).'. The difference is '.Rupees::format(abs($expected - $closing)).'. A line may be missing.']);
            }
        }

        if (count($read->rows) > self::MANY_LINES && $statement->status === 'checking') {
            $statement->update(['status' => 'adding']);
            AddLargeStatement::dispatch($company, $id, (string) $this->context->userId(), $closing)->afterCommit();

            return to_route('bank', $company)->with('done', 'We are sorting '.count($read->rows).' lines. You can go on with other work.');
        }

        try {
            $statement = $add->handle($statement, $read, $closing);
        } catch (DomainException) {
            return to_route('bank', $company);
        }

        $open = BankLine::query()->open()->where('statement_id', $id)->count();
        $done = $statement->new_lines - $open;

        return to_route('bank', $company)->with('done', $statement->new_lines === 0 ? 'All these lines were here already.' : "{$statement->new_lines} ".Str::plural('line', $statement->new_lines)." added. Sorted: {$done}. Waiting for you: {$open}.");
    }

    public function remove(string $company, string $id, RemoveStatement $remove): RedirectResponse
    {
        try {
            $remove->handle(Statement::query()->with('account')->findOrFail($id));
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['statement' => $e->getMessage()]);
        }

        return to_route('bank', $company)->with('done', 'The file and its lines are taken back.');
    }

    private function previous(Statement $statement): ?Statement
    {
        return Statement::query()->where('account_id', $statement->account_id)->where('status', 'added')->orderByDesc('to_day')->first();
    }
}
