<?php

declare(strict_types=1);

namespace App\Modules\Packs;

use App\Modules\Approvals\Models\Comment;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\BankMatch;
use App\Modules\Bank\Models\Statement;
use App\Modules\Companies\Models\Company;
use App\Modules\Documents\Models\Document;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\Payee;
use App\Modules\Identity\Models\User;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\Receipt;
use App\Modules\Invoices\Support\InvoicePaper;
use App\Modules\Months\Models\ClosedMonth;
use App\Modules\Months\MonthCheck;
use App\Modules\Packs\Models\Pack;
use App\Modules\Questions\Models\Question;
use App\Modules\Salaries\Models\SalarySheet;
use App\Modules\StaffMoney\Models\Advance;
use App\Modules\StaffMoney\Models\Payback;
use App\Modules\Vouchers\Http\VoucherController;
use App\Modules\Vouchers\Models\Voucher;
use App\Support\India\States;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Puts everything of a period in one ZIP: an Excel index, and each file under a clear name.
 * Salaries are in it only when the person who asked may see them.
 */
final class PackBuilder
{
    private ZipArchive $zip;

    private Pack $pack;

    /** @var array<string, true> names that are taken */
    private array $names = [];

    /** @var list<string> files to remove after the ZIP is written */
    private array $temporary = [];

    private int $files = 0;

    public function __construct(private readonly MonthCheck $check, private readonly InvoicePaper $paper, private readonly VoucherController $vouchers) {}

    /** @return array{file: string, files: int} the ZIP on this server. The caller stores and removes it. */
    public function build(Pack $pack): array
    {
        $this->pack = $pack;
        $file = (string) tempnam(sys_get_temp_dir(), 'pack');
        $this->zip = new ZipArchive;
        $this->zip->open($file, ZipArchive::OVERWRITE) === true || throw new RuntimeException('The ZIP cannot be written.');

        try {
            $book = new Workbook;
            $this->summary($book);
            $this->moneyOut($book);
            $this->invoices($book);
            $this->gst($book);
            $this->moneyIn($book);
            $this->bank($book);
            $this->staff($book);
            $this->questions($book);
            $pack->has_salaries && $this->salaries($book);
            $pack->is_everything && $this->people($book);
            $index = $this->temporary();
            $book->save($index);
            $this->zip->addFile($index, 'Index.xlsx');
            $this->zip->close() || throw new RuntimeException('The ZIP cannot be written.');
        } finally {
            array_map(unlink(...), $this->temporary);
        }

        return ['file' => $file, 'files' => $this->files];
    }

    private function summary(Workbook $book): void
    {
        $company = Company::query()->findOrFail($this->pack->company_id);
        $closed = $this->pack->is_everything ? null : ClosedMonth::query()->with('closer')->whereNull('opened_at')->whereDate('month', $this->pack->from_day)->first();
        $rows = [
            ['Company', $company->name], ['GSTIN', $company->gstin ?? 'None'], ['PAN', $company->pan], ['Period', $this->pack->from_day->format('j F Y').' to '.$this->pack->to_day->format('j F Y')],
            ['Status', $closed !== null ? "Closed by {$closed->closer->name} on {$closed->created_at->format('j F Y')}" : ($this->pack->is_everything ? 'All data' : 'INCOMPLETE. The month is not closed yet.')],
            ['Note', $closed?->note], ['Salaries', $this->pack->has_salaries ? 'Included' : 'Left out, also bank statement files that show them, because the person who made this pack may not see salaries'],
            ['Made on', now('Asia/Kolkata')->format('j F Y, g:i a')],
        ];

        if (! $this->pack->is_everything) {
            foreach ($this->check->for(CarbonImmutable::parse($this->pack->from_day)) as $check) {
                $rows[] = [$check['title'], ($check['count'] === 0 ? 'OK. ' : 'MISSING. ').$check['note']];
            }
        }

        $book->sheet('Summary', ['What' => 'text', 'Details' => 'text'], $rows);
    }

    private function moneyOut(Workbook $book): void
    {
        $rows = [];
        $query = Expense::query()->with('payee', 'category', 'adder', 'bill', 'voucher')->where('status', '!=', ExpenseStatus::Draft)->whereNull('cancelled_at')->whereBetween('spent_on', $this->days())->when(! $this->pack->has_salaries, fn (Builder $q) => $q->whereNotIn('category_id', $this->private()));
        $deciders = User::query()->whereIn('id', (clone $query)->select('decided_by'))->pluck('name', 'id');

        foreach ($query->orderBy('spent_on')->orderBy('id')->lazy(200) as $e) {
            $name = "{$e->spent_on?->format('Y-m-d')} {$e->payee?->name} ".intdiv((int) $e->amount_paise, 100);
            $bill = $e->bill === null ? null : $this->document($e->bill, '3 Bills', $name);
            $voucher = $e->voucher === null ? null : $this->made($this->vouchers->bytes($e->voucher), '4 Vouchers', str_replace('/', '-', $e->voucher->number).' '.$e->payee?->name.'.pdf');
            $rows[] = [
                $e->spent_on?->toDateString(), $e->payee?->name, $e->payee?->gstin, $e->category?->group, $e->category?->name, $e->amount_paise, $e->gst_paise, $e->paid_from?->label(), $e->paid_how, $e->reference, $e->bill_number,
                $e->status === ExpenseStatus::Approved ? 'Yes' : ucfirst($e->status->value), $e->decided_by === null ? null : (string) ($deciders[$e->decided_by] ?? ''), $e->adder->name, $e->purpose,
                $bill !== null ? 'Bill' : ($voucher !== null ? "Voucher {$e->voucher->number}" : 'MISSING'), $e->no_bill_reason, $bill, $voucher,
            ];
        }

        $book->sheet('Money out', [
            'Date' => 'date', 'Paid to' => 'text', 'GSTIN' => 'text', 'Group' => 'text', 'Category' => 'text', 'Amount' => 'money', 'GST in it' => 'money', 'Paid from' => 'text', 'How' => 'text', 'Reference' => 'text', 'Bill number' => 'text',
            'Approved' => 'text', 'Approved by' => 'text', 'Added by' => 'text', 'Note' => 'text', 'Proof' => 'text', 'Why no bill' => 'text', 'Bill file' => 'file', 'Voucher file' => 'file',
        ], $rows);
    }

    private function invoices(Workbook $book): void
    {
        $rows = [];

        foreach (Invoice::query()->final()->with('customer', 'lines', 'against')->whereBetween('dated', $this->days())->orderBy('dated')->orderBy('number')->lazy(100) as $i) {
            $sign = $i->kind === 'credit_note' ? -1 : 1;
            $inr = fn (int $amount): int => $sign * Money::share($amount, $i->inr_rate_micros, 1_000_000);
            $rows[] = [
                $i->number, match ($i->kind) {
                    'credit_note' => 'Credit note', 'debit_note' => 'Debit note', default => 'Invoice',
                }, $i->dated->toDateString(), $i->customer->name, $i->customer->gstin, $i->customer->country === 'IN' ? States::name((string) $i->customer->state_code) : $i->customer->country, $i->supply?->title(),
                $i->lines->pluck('sac')->filter()->unique()->implode(', '), $inr($i->net), $inr($i->cgst), $inr($i->sgst), $inr($i->igst), $sign * $i->total_inr_paise,
                $i->currency, $i->currency === 'INR' ? null : $sign * $i->total, $i->currency === 'INR' ? null : (string) ($i->inr_rate_micros / 1_000_000), $i->against?->number, $i->reason,
                $this->made($this->paper->pdf($i), '2 Invoices', $this->paper->fileName($i)),
            ];
        }

        $book->sheet('Invoices', [
            'Number' => 'text', 'Kind' => 'text', 'Date' => 'date', 'Customer' => 'text', 'GSTIN' => 'text', 'State or country' => 'text', 'Type' => 'text', 'SAC' => 'text', 'Before tax, ₹' => 'money', 'CGST' => 'money', 'SGST' => 'money', 'IGST' => 'money', 'Total, ₹' => 'money',
            'Currency' => 'text', 'Total in currency' => 'money', 'Rate' => 'text', 'Against' => 'text', 'Reason' => 'text', 'File' => 'file',
        ], $rows);
    }

    /** Sums for the CA to compare. This is not a GST return. */
    private function gst(Workbook $book): void
    {
        $sums = [];

        foreach (Invoice::query()->final()->whereBetween('dated', $this->days())->get() as $i) {
            $key = $i->dated->format('Y-m').'|'.($i->supply?->title() ?? '');
            $sign = $i->kind === 'credit_note' ? -1 : 1;

            foreach (['net', 'cgst', 'sgst', 'igst'] as $part) {
                $sums[$key][$part] = ($sums[$key][$part] ?? 0) + $sign * Money::share($i->{$part}, $i->inr_rate_micros, 1_000_000);
            }
        }

        ksort($sums);
        $rows = array_map(fn (string $key, array $s): array => [...explode('|', $key, 2), 'Sales', $s['net'], $s['cgst'], $s['sgst'], $s['igst'], $s['cgst'] + $s['sgst'] + $s['igst']], array_keys($sums), $sums);
        $bills = Expense::query()->counted()->whereBetween('spent_on', $this->days())->whereNotNull('bill_id')->where('gst_paise', '>', 0)->selectRaw("to_char(spent_on, 'YYYY-MM') as month, sum(amount_paise - gst_paise) as net, sum(gst_paise) as gst")->groupBy('month')->orderBy('month')->toBase()->get();

        foreach ($bills as $b) {
            $rows[] = [(string) $b->month, 'GST on bills. Check what can be claimed', 'Purchases', (int) $b->net, null, null, null, (int) $b->gst];
        }

        $book->sheet('GST summary', ['Month' => 'text', 'Type' => 'text', 'Side' => 'text', 'Before tax' => 'money', 'CGST' => 'money', 'SGST' => 'money', 'IGST' => 'money', 'GST' => 'money'], $rows);
    }

    private function moneyIn(Workbook $book): void
    {
        $rows = [];

        foreach (Receipt::query()->with('invoice.customer')->whereNull('cancelled_at')->whereBetween('dated', $this->days())->orderBy('dated')->get() as $r) {
            $isForeign = $r->invoice->currency !== 'INR';
            $fira = $r->fira_id === null ? null : Document::query()->find($r->fira_id);
            $rows[] = [
                $r->dated->toDateString(), $r->invoice->customer->name, $r->invoice->number, $r->received_paise, $r->tds_paise, $r->charges_paise, $r->exchange_paise, $r->reference,
                ! $isForeign ? 'Not needed' : ($fira === null ? 'MISSING' : 'Yes'), $fira === null ? null : $this->document($fira, '5 Bank certificates', "{$r->dated->format('Y-m-d')} ".str_replace('/', '-', (string) $r->invoice->number)),
            ];
        }

        $book->sheet('Money in', ['Date' => 'date', 'Customer' => 'text', 'Invoice' => 'text', 'Received' => 'money', 'TDS cut' => 'money', 'Bank charges' => 'money', 'Exchange gain or loss' => 'money', 'Reference' => 'text', 'FIRA or FIRC' => 'text', 'File' => 'file'], $rows);
    }

    private function bank(Workbook $book): void
    {
        foreach (Statement::query()->with('account', 'document')->where('status', 'added')->whereDate('from_day', '<=', $this->pack->to_day)->whereDate('to_day', '>=', $this->pack->from_day)->orderBy('from_day')->get() as $s) {
            // The bank's own file shows salary lines, so it follows the same rule.
            if ($this->pack->has_salaries || BankLine::query()->where('statement_id', $s->id)->whereIn('category_id', $this->private())->doesntExist()) {
                $this->document($s->document, '1 Bank statements', "{$s->account->name} {$s->from_day?->format('Y-m-d')} to {$s->to_day?->format('Y-m-d')}");
            }
        }

        $private = array_flip($this->private()->pluck('id')->all());
        $rows = (function () use ($private): iterable {
            foreach (BankLine::query()->with('account', 'category', 'matches')->whereBetween('dated', $this->days())->orderBy('dated')->orderBy('position')->lazy(500) as $l) {
                $hidden = ! $this->pack->has_salaries && isset($private[$l->category_id ?? '']);
                yield [
                    $l->account->name, $l->dated->toDateString(), $hidden ? 'Salary payment, hidden' : $l->words, $hidden ? null : $l->reference, $l->isIn() || $hidden ? null : $l->size(), $l->isIn() ? $l->size() : null, $hidden ? null : $l->balance_paise,
                    $l->means?->label(), $hidden ? 'Salaries' : $l->category?->name, $l->state === 'done' ? $l->matches->map(fn (BankMatch $m): string => ucfirst(strtolower((string) preg_replace('/(?<!^)[A-Z]/', ' $0', $m->subject_type))))->unique()->implode(', ') : 'OPEN',
                ];
            }
        })();
        $book->sheet('Bank', ['Account' => 'text', 'Date' => 'date', 'Words' => 'text', 'Reference' => 'text', 'Out' => 'money', 'In' => 'money', 'Balance' => 'money', 'What' => 'text', 'Category' => 'text', 'Matched with' => 'text'], $rows);
    }

    private function staff(Workbook $book): void
    {
        $rows = [];

        foreach (Payback::query()->with('user')->whereNull('cancelled_at')->whereBetween('dated', $this->days())->orderBy('dated')->get() as $p) {
            $rows[] = [$p->dated->toDateString(), $p->user->name, 'Paid back', $p->number, $p->paid_paise, $p->from_advance_paise, $p->paid_how, $p->reference];
        }

        $names = User::query()->whereIn('id', Advance::query()->select('user_id'))->pluck('name', 'id');

        foreach (Advance::query()->whereNull('cancelled_at')->whereBetween('dated', $this->days())->orderBy('dated')->get() as $a) {
            $rows[] = [$a->dated->toDateString(), (string) ($names[$a->user_id] ?? ''), $a->amount_paise < 0 ? 'Advance returned' : 'Advance given', null, abs($a->amount_paise), null, $a->paid_how, $a->reference];
        }

        $book->sheet('Staff money', ['Date' => 'date', 'Person' => 'text', 'What' => 'text', 'Slip' => 'text', 'Amount' => 'money', 'Taken off advance' => 'money', 'How' => 'text', 'Reference' => 'text'], $rows);
    }

    private function questions(Workbook $book): void
    {
        $questions = Question::query()->with('asker', 'assignee')->when(! $this->pack->is_everything, fn (Builder $q) => $q->whereBetween('month', $this->days()))->oldest()->get();
        $answers = Comment::query()->with('user')->where('subject_type', 'Question')->whereIn('subject_id', $questions->modelKeys())->oldest()->get()->groupBy('subject_id');
        // A question about a salary shows the amount, so it follows the same rule.
        $hidden = $this->pack->has_salaries ? [] : [...Expense::query()->whereIn('category_id', $this->private())->pluck('id'), ...BankLine::query()->whereIn('category_id', $this->private())->pluck('id')];
        $book->sheet('Questions', ['Date' => 'date', 'About' => 'text', 'Asked by' => 'text', 'To' => 'text', 'Question' => 'text', 'Answers' => 'text', 'State' => 'text'], $questions->reject(fn (Question $q): bool => in_array($q->subject_id, $hidden, true) && $q->subject_id !== null)
            ->map(fn (Question $q): array => [$q->created_at->toDateString(), $q->about, $q->asker->name, $q->assignee->name, $q->body, $answers->get($q->id)?->map(fn (Comment $c): string => "{$c->user->name}: {$c->body}")->implode("\n"), ucfirst($q->state)])->values()->all());
    }

    private function salaries(Workbook $book): void
    {
        $rows = [];

        foreach (SalarySheet::query()->whereNull('removed_at')->whereBetween('month', $this->days())->orderBy('month')->get() as $s) {
            $file = Document::query()->find($s->document_id);
            $file === null || $this->document($file, '6 Salary sheets', $s->month->format('Y-m'));

            foreach ($s->rows as $row) {
                $rows[] = [$s->month->toDateString(), $row['name'], $row['paise']];
            }
        }

        $book->sheet('Salaries', ['Month' => 'date', 'Person' => 'text', 'Paid' => 'money'], $rows);
    }

    /** Only in "All data", so a company can leave with everything it has. */
    private function people(Workbook $book): void
    {
        $book->sheet('Customers', ['Name' => 'text', 'GSTIN' => 'text', 'Country' => 'text', 'State' => 'text', 'Address' => 'text', 'Email' => 'text', 'Mobile' => 'text', 'Currency' => 'text'], Customer::query()->orderBy('name')->get()->map(fn (Customer $c): array => [$c->name, $c->gstin, $c->country, $c->state_code, $c->address, $c->email, $c->mobile, $c->currency])->all());
        $book->sheet('Shops and providers', ['Name' => 'text', 'GSTIN' => 'text'], Payee::query()->orderBy('name')->get()->map(fn (Payee $p): array => [$p->name, $p->gstin])->all());
        $rows = [];

        // Vouchers that a bill replaced are kept too.
        foreach (Voucher::query()->whereNotNull('ended_at')->whereBetween('dated', $this->days())->when(! $this->pack->has_salaries, fn (Builder $q) => $q->whereNotIn('expense_id', Expense::query()->whereIn('category_id', $this->private())->select('id')))->orderBy('number')->lazy(200) as $v) {
            $rows[] = [$v->number, $v->dated->toDateString(), $v->ended_why, $this->made($this->vouchers->bytes($v), '4 Vouchers/Ended', str_replace('/', '-', $v->number).'.pdf')];
        }

        $book->sheet('Ended vouchers', ['Number' => 'text', 'Date' => 'date', 'Why' => 'text', 'File' => 'file'], $rows);
    }

    /** @return Builder<Category> */
    private function private(): Builder
    {
        return Category::query()->where('is_private', true)->select('id');
    }

    /** @return array{0: string, 1: string} */
    private function days(): array
    {
        return [$this->pack->from_day->toDateString(), $this->pack->to_day->toDateString()];
    }

    private function document(Document $document, string $folder, string $name): ?string
    {
        $from = Storage::disk(Document::disk())->readStream($document->path);

        if ($from === null) {
            return null;
        }

        $file = $this->temporary();
        $to = fopen($file, 'w');

        if ($to === false) {
            throw new RuntimeException('No space to make the pack.');
        }

        stream_copy_to_stream($from, $to);
        fclose($to);
        fclose($from);

        return $this->put($file, $folder, $name.'.'.pathinfo($document->path, PATHINFO_EXTENSION));
    }

    private function made(string $bytes, string $folder, string $name): string
    {
        file_put_contents($file = $this->temporary(), $bytes);

        return $this->put($file, $folder, $name);
    }

    /** Two files never get the same name, and a name never has signs that Windows refuses. */
    private function put(string $file, string $folder, string $name): string
    {
        $name = str_replace(['/', '\\'], ' ', $name); // Otherwise "A/B" would become a folder
        $ending = pathinfo($name, PATHINFO_EXTENSION);
        $plain = mb_substr(trim((string) preg_replace('/[^\pL\pN._-]+/u', ' ', pathinfo($name, PATHINFO_FILENAME)), ' .'), 0, 90);
        $path = "{$folder}/{$plain}.{$ending}";

        for ($n = 2; isset($this->names[mb_strtolower($path)]); $n++) {
            $path = "{$folder}/{$plain} ({$n}).{$ending}";
        }

        $this->names[mb_strtolower($path)] = true;
        $this->zip->addFile($file, $path);
        $this->files++;

        return $path;
    }

    private function temporary(): string
    {
        return $this->temporary[] = (string) tempnam(sys_get_temp_dir(), 'part');
    }
}
