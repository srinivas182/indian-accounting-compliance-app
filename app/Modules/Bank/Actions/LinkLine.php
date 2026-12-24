<?php

declare(strict_types=1);

namespace App\Modules\Bank\Actions;

use App\Modules\Bank\Enums\Means;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\BankMatch;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Events\ExpenseSettled;
use App\Modules\Expenses\Models\Expense;
use App\Modules\History\History;
use App\Modules\Invoices\Actions\RecordReceipt;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\Receipt;
use App\Modules\StaffMoney\Models\Advance;
use App\Modules\StaffMoney\Models\PaybackItem;
use App\Support\Money\Money;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Joins a bank line to what it paid for, and takes that apart again. */
final readonly class LinkLine
{
    private const MADE_HERE = 'made_here';

    public function __construct(private RecordReceipt $receipts, private History $history) {}

    /**
     * @param  list<string>  $ids  one payment can cover several bills
     * @param  string|null  $by  null when a rule made the match
     *
     * @throws DomainException with words that can be shown to the person
     */
    public function handle(BankLine $line, string $type, array $ids, ?string $by = null, int $tdsPaise = 0): BankLine
    {
        return DB::transaction(function () use ($line, $type, $ids, $by, $tdsPaise): BankLine {
            $line = BankLine::query()->lockForUpdate()->findOrFail($line->id);

            if ($line->matches()->exists()) {
                throw new DomainException('This line is matched already.');
            }

            match ($type) {
                'Expense' => $this->expenses($line, $ids, $by),
                'Invoice' => $this->invoice($line, $ids[0], $by, $tdsPaise),
                'Receipt' => $this->simple($line, 'Receipt', $ids[0], $by, Means::Sale),
                'Payback', 'Advance' => $this->simple($line, $type, $ids[0], $by, Means::Staff),
                'Cash' => $this->cash($line, $ids[0], $by),
                'BankLine' => $this->transfer($line, $ids[0], $by),
                'Refund' => $this->refund($line, $ids[0], $by),
                default => throw new DomainException('Choose what this belongs to.'),
            };

            $line->update(['state' => 'done', 'maybe' => null]);

            if ($by !== null) {
                $this->history->record('bank.matched', $line, after: ['name' => $line->party ?? mb_substr($line->words, 0, 60), 'amount_paise' => $line->size()], byUserId: $by);
            }

            return $line;
        });
    }

    /** Takes the match apart. The app does not suggest the same one again. */
    public function undo(BankLine $line, ?string $by): void
    {
        DB::transaction(function () use ($line, $by): void {
            $line = BankLine::query()->lockForUpdate()->findOrFail($line->id);
            $matches = $line->matches()->get();

            foreach ($matches as $match) {
                $match->update(['ended_at' => now()]);

                if ($match->subject_type === 'Expense' && $match->was_paid_from !== null) {
                    $expense = Expense::query()->findOrFail($match->subject_id);
                    $expense->update(['paid_from' => $match->was_paid_from]);
                    ExpenseSettled::dispatch($expense);
                }

                if ($match->subject_type === 'Receipt' && $match->was_paid_from === self::MADE_HERE) {
                    Receipt::query()->whereKey($match->subject_id)->update(['cancelled_at' => now()]);
                }

                if ($match->subject_type === 'Advance' && $match->was_paid_from === self::MADE_HERE) {
                    Advance::query()->whereKey($match->subject_id)->update(['cancelled_at' => now()]);
                }

                if ($match->subject_type === 'BankLine') {
                    $other = BankLine::query()->findOrFail($match->subject_id);
                    BankMatch::query()->where('bank_line_id', $other->id)->where('subject_id', $line->id)->whereNull('ended_at')->update(['ended_at' => now()]);
                    $other->update(['state' => 'open', 'means' => null, 'category_id' => null, 'said_no' => [...($other->said_no ?? []), $line->id]]);
                }
            }

            $refused = $matches->map(fn (BankMatch $m): string => $m->subject_type === 'Receipt' ? (string) Receipt::query()->whereKey($m->subject_id)->value('invoice_id') : $m->subject_id)->all();
            $line->update(['state' => 'open', 'maybe' => null, 'said_no' => array_values(array_unique([...($line->said_no ?? []), ...$refused]))]);
            $this->history->record('bank.unmatched', $line, after: ['name' => $line->party ?? mb_substr($line->words, 0, 60), 'amount_paise' => $line->size()], byUserId: $by);
        });
    }

    /** @param list<string> $ids */
    private function expenses(BankLine $line, array $ids, ?string $by): void
    {
        $expenses = Expense::query()->whereIn('id', $ids)->whereNull('cancelled_at')->lockForUpdate()->get();
        $sum = (int) $expenses->sum('amount_paise');

        if ($expenses->count() !== count($ids) || $line->isIn()) {
            throw new DomainException('Choose the bills again. The list has changed.');
        }

        if ($sum !== $line->size()) {
            throw new DomainException('The bills add up to '.Money::format($sum, 'INR').', but '.Money::format($line->size(), 'INR').' was paid.');
        }

        if (BankMatch::live('Expense')->whereIn('subject_id', $ids)->exists()) {
            throw new DomainException('One of these bills is matched with another payment.');
        }

        foreach ($expenses as $expense) {
            if ($expense->paid_from === PaidFrom::Own && PaybackItem::isPaidBack($expense->id)) {
                throw new DomainException('This was paid back to the person already. Cancel the pay-back first, or ask them to return the money.');
            }

            $this->match($line, 'Expense', $expense->id, (int) $expense->amount_paise, $by, $expense->paid_from === PaidFrom::Company ? null : $expense->paid_from?->value);

            if ($expense->paid_from !== PaidFrom::Company) {
                $expense->update(['paid_from' => PaidFrom::Company, 'paid_how' => $expense->paid_how ?? 'bank']);
                ExpenseSettled::dispatch($expense);
            }
        }

        $line->fill(['means' => Means::Cost, 'category_id' => $expenses->first()?->category_id]);
    }

    private function invoice(BankLine $line, string $id, ?string $by, int $tdsPaise): void
    {
        $invoice = Invoice::query()->findOrFail($id);
        $receipt = $this->receipts->handle($invoice, $line->dated->toDateString(), $line->amount_paise, $tdsPaise, 0, $invoice->currency === 'INR' ? null : $invoice->leftToPay(), $line->reference === null ? null : mb_substr($line->reference, 0, 60));
        $this->match($line, 'Receipt', $receipt->id, $line->size(), $by, self::MADE_HERE);
        $line->fill(['means' => Means::Sale, 'category_id' => null]);
    }

    private function simple(BankLine $line, string $type, string $id, ?string $by, Means $means): void
    {
        if (BankMatch::live($type)->where('subject_id', $id)->exists()) {
            throw new DomainException('This is matched with another line already.');
        }

        $this->match($line, $type, $id, $line->size(), $by);
        $line->fill(['means' => $means, 'category_id' => null]);
    }

    /** Cash from the bank that a person now holds, such as the office cash box. */
    private function cash(BankLine $line, string $userId, ?string $by): void
    {
        if ($line->isIn()) {
            throw new DomainException('Only money that went out can be given to a person.');
        }

        $advance = Advance::create(['user_id' => $userId, 'amount_paise' => $line->size(), 'dated' => $line->dated->toDateString(), 'paid_how' => 'cash', 'reference' => $line->reference === null ? null : mb_substr($line->reference, 0, 60), 'recorded_by' => $by]);
        $this->match($line, 'Advance', $advance->id, $line->size(), $by, self::MADE_HERE);
        $line->fill(['means' => Means::Staff, 'category_id' => null]);
    }

    private function transfer(BankLine $line, string $id, ?string $by): void
    {
        $other = BankLine::query()->lockForUpdate()->findOrFail($id);

        if ($other->amount_paise !== -$line->amount_paise || $other->matches()->exists()) {
            throw new DomainException('The other line does not fit any more.');
        }

        foreach ([[$line, $other], [$other, $line]] as [$one, $two]) {
            $this->match($one, 'BankLine', $two->id, $one->size(), $by);
            $one->fill(['means' => Means::Transfer, 'category_id' => null]);
        }

        $other->fill(['state' => 'done', 'maybe' => null])->save();
    }

    /** A refund lowers the cost it belongs to. When there was no bill yet, the two lines cancel out. */
    private function refund(BankLine $line, string $id, ?string $by): void
    {
        $paid = BankLine::query()->lockForUpdate()->findOrFail($id);

        if (! $line->isIn() || $paid->isIn() || $paid->size() < $line->size()) {
            throw new DomainException('A refund cannot be more than what was paid.');
        }

        $this->match($line, 'BankLine', $paid->id, $line->size(), $by);
        $cancelsOut = $paid->size() === $line->size() && ! $paid->matches()->exists();
        $line->fill(['means' => Means::Refund, 'category_id' => $cancelsOut ? null : $paid->category_id]);

        if ($cancelsOut) {
            $this->match($paid, 'BankLine', $line->id, $line->size(), $by);
            $paid->update(['state' => 'done', 'means' => Means::Refund, 'category_id' => null, 'maybe' => null]);
        }
    }

    private function match(BankLine $line, string $type, string $id, int $paise, ?string $by, ?string $was = null): void
    {
        BankMatch::create(['bank_line_id' => $line->id, 'subject_type' => $type, 'subject_id' => $id, 'amount_paise' => $paise, 'made_by' => $by, 'was_paid_from' => $was]);
    }
}
