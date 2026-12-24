<?php

declare(strict_types=1);

namespace App\Modules\Bank\Matching;

use App\Modules\Bank\Actions\LinkLine;
use App\Modules\Bank\Enums\Means;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\BankMatch;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\Receipt;
use App\Modules\Months\MonthIsClosed;
use App\Modules\StaffMoney\Models\Advance;
use App\Modules\StaffMoney\Models\Payback;
use App\Support\Money\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds what a bank line belongs to.
 *
 * A clear match is made at once: the same amount, a close date, and the same name or bank reference,
 * and only one thing fits. Everything else is only suggested, and a person says yes or no.
 * It is better to ask than to match wrongly.
 */
final readonly class Matcher
{
    /** TDS rates customers usually cut, in hundredths of a percent, on the amount before GST. */
    private const TDS = [1_000, 200, 100, 500];

    public function __construct(private LinkLine $link) {}

    /** Returns true when the line was matched. */
    public function run(BankLine $line): bool
    {
        if ($line->state !== 'open' || $line->matches()->exists()) {
            return false;
        }

        $found = array_values(array_filter($line->isIn() ? $this->forMoneyIn($line) : $this->forMoneyOut($line), fn (Candidate $c): bool => ! $line->refused($c->id)));
        $clear = array_values(array_filter($found, fn (Candidate $c): bool => $c->isClear));

        if (count($clear) === 1) {
            try {
                $this->link->handle($line, $clear[0]->type, [$clear[0]->id]);

                return true;
            } catch (MonthIsClosed) {
                // Only suggested. The month must be opened first.
                $line->refresh();
            }
        }

        // Two clear ones are not clear any more.
        usort($found, fn (Candidate $a, Candidate $b): int => [$b->isClear, $a->days] <=> [$a->isClear, $b->days]);
        $best = $found[0] ?? null;
        $line->update(['maybe' => $best === null ? null : array_filter(['type' => $best->type, 'id' => $best->id, 'why' => $best->why, 'tds_paise' => $best->tdsPaise])]);

        return false;
    }

    /** @return list<Candidate> */
    private function forMoneyOut(BankLine $line): array
    {
        return [...$this->expenses($line), ...$this->staff($line), ...$this->ownTransfer($line)];
    }

    /** @return list<Candidate> */
    private function forMoneyIn(BankLine $line): array
    {
        return [...$this->receipts($line), ...$this->invoices($line), ...$this->returnedAdvances($line), ...$this->refunds($line), ...$this->ownTransfer($line)];
    }

    /** @return list<Candidate> */
    private function expenses(BankLine $line): array
    {
        $list = [];
        $expenses = Expense::query()->with('payee')->whereNull('cancelled_at')->whereIn('status', [ExpenseStatus::Approved, ExpenseStatus::Waiting])
            ->where('amount_paise', $line->size())->whereIn('paid_from', [PaidFrom::Company, PaidFrom::NotPaid, PaidFrom::Own])
            ->whereBetween('spent_on', [$line->dated->copy()->subDays(180)->toDateString(), $line->dated->copy()->addDays(4)->toDateString()])
            ->whereNotIn('id', BankMatch::live('Expense')->select('subject_id'))->limit(50)->get();

        foreach ($expenses as $expense) {
            $days = $this->days($line, $expense->spent_on);
            $named = BankWords::hasName($line->words, $expense->payee?->name);
            $referred = BankWords::hasReference($line->words, $expense->reference, $line->reference) || BankWords::hasReference($line->words, $expense->bill_number, $line->reference);
            $name = $expense->payee->name ?? 'this bill';

            // Paid with own money, and yet the company's bank shows the same: never decided by a rule.
            if ($expense->paid_from === PaidFrom::Own) {
                if (($named || $referred) && $days <= 7) {
                    $list[] = new Candidate('Expense', $expense->id, false, $days, "{$name} was marked as paid with own money. Did the company pay it?");
                }

                continue;
            }

            // A bill to pay can be paid weeks later. A payment already made shows within days.
            $near = $expense->paid_from === PaidFrom::NotPaid ? 90 : 7;

            if (($named || $referred) && $days <= $near) {
                $list[] = new Candidate('Expense', $expense->id, true, $days, $referred ? 'Same amount and reference' : 'Same amount and name');
            } elseif ($days <= 4 || (($named || $referred) && $days <= 180)) {
                $list[] = new Candidate('Expense', $expense->id, false, $days, $named ? 'Same amount and name, but the dates are far apart' : 'Same amount in the same days, but another name');
            }
        }

        return $list;
    }

    /** @return list<Candidate> */
    private function staff(BankLine $line): array
    {
        $near = fn (Builder $q): Builder => $q->whereNull('cancelled_at')->whereBetween('dated', $this->around($line, 5));
        $list = [];

        foreach (Payback::query()->tap($near)->with('user')->where('paid_paise', $line->size())->where(fn (Builder $q) => $q->whereNull('paid_how')->orWhere('paid_how', '!=', 'cash'))->whereNotIn('id', BankMatch::live('Payback')->select('subject_id'))->get() as $payback) {
            $sure = BankWords::hasName($line->words, $payback->user->name) || BankWords::hasReference($line->words, $payback->reference, $line->reference);
            $list[] = new Candidate('Payback', $payback->id, $sure, $this->days($line, $payback->dated), "Pay-back to {$payback->user->name}");
        }

        foreach (Advance::query()->tap($near)->where('amount_paise', $line->size())->where('paid_how', '!=', 'cash')->whereNotIn('id', BankMatch::live('Advance')->select('subject_id'))->get() as $advance) {
            $list[] = new Candidate('Advance', $advance->id, BankWords::hasReference($line->words, $advance->reference, $line->reference), $this->days($line, $advance->dated), 'Money given to staff in advance');
        }

        return $list;
    }

    /** @return list<Candidate> */
    private function returnedAdvances(BankLine $line): array
    {
        return array_values(Advance::query()->whereNull('cancelled_at')->whereBetween('dated', $this->around($line, 5))->where('amount_paise', -$line->size())->whereNotIn('id', BankMatch::live('Advance')->select('subject_id'))->get()
            ->map(fn (Advance $a): Candidate => new Candidate('Advance', $a->id, BankWords::hasReference($line->words, $a->reference, $line->reference), $this->days($line, $a->dated), 'Advance that came back'))->all());
    }

    /**
     * The same amount leaves one account and reaches another.
     *
     * @return list<Candidate>
     */
    private function ownTransfer(BankLine $line): array
    {
        return array_values(BankLine::query()->where('account_id', '!=', $line->account_id)->where('amount_paise', -$line->amount_paise)->whereBetween('dated', $this->around($line, 3))
            ->whereNotIn('id', BankMatch::live('BankLine')->select('subject_id'))->whereNotIn('id', BankMatch::query()->whereNull('ended_at')->select('bank_line_id'))->get()
            ->map(fn (BankLine $other): Candidate => new Candidate('BankLine', $other->id, $line->means === Means::Transfer || $other->means === Means::Transfer, $this->days($line, $other->dated), 'Moved between your own accounts'))->all());
    }

    /**
     * Payments a person wrote down before the statement came.
     *
     * @return list<Candidate>
     */
    private function receipts(BankLine $line): array
    {
        $list = [];

        foreach (Receipt::query()->with('invoice.customer')->whereNull('cancelled_at')->where('received_paise', $line->size())->whereBetween('dated', $this->around($line, 5))->whereNotIn('id', BankMatch::live('Receipt')->select('subject_id'))->get() as $receipt) {
            $sure = BankWords::hasName($line->words, $receipt->invoice->customer->name) || BankWords::hasReference($line->words, $receipt->reference, $line->reference);
            $list[] = new Candidate('Receipt', $receipt->id, $sure, $this->days($line, $receipt->dated), "Payment for {$receipt->invoice->number}");
        }

        return $list;
    }

    /** @return list<Candidate> */
    private function invoices(BankLine $line): array
    {
        $list = [];

        foreach (Invoice::query()->final()->where('kind', 'invoice')->with('customer')->whereDate('dated', '<=', $line->dated->copy()->addDays(3))->whereDate('dated', '>=', $line->dated->copy()->subDays(400))->get() as $invoice) {
            $left = $invoice->leftToPay();

            if ($left <= 0) {
                continue;
            }

            $days = $this->days($line, $invoice->dated);
            $named = BankWords::hasName($line->words, $invoice->customer->name) || $this->hasNumber($line->words, $invoice->number);

            if ($invoice->currency !== 'INR') {
                // The bank takes its part and the rate moves, so a person always confirms.
                $expected = Money::share($left, $invoice->inr_rate_micros, 1_000_000);

                if ($line->size() >= intdiv($expected * 93, 100) && $line->size() <= intdiv($expected * 106, 100)) {
                    $list[] = new Candidate('Invoice', $invoice->id, false, $days, "Close to {$invoice->number} from {$invoice->customer->name}, ".Money::format($left, $invoice->currency));
                }

                continue;
            }

            if ($left === $line->size()) {
                $list[] = new Candidate('Invoice', $invoice->id, $named, $days, $named ? 'Same amount and customer' : "Same amount as {$invoice->number}, but another name");

                continue;
            }

            foreach (self::TDS as $rate) {
                $tds = Money::share($invoice->net, $rate, 10_000);

                if ($tds > 0 && $left - $tds === $line->size()) {
                    $list[] = new Candidate('Invoice', $invoice->id, false, $days, "{$invoice->customer->name} may have cut ".rtrim(rtrim(number_format($rate / 100, 2), '0'), '.').'% TDS from '.$invoice->number, $tds);
                    break;
                }
            }
        }

        return $list;
    }

    /**
     * Money that was paid and came back from the same side.
     *
     * @return list<Candidate>
     */
    private function refunds(BankLine $line): array
    {
        if ($line->party === null && $line->means !== Means::Refund) {
            return [];
        }

        return array_values(BankLine::query()->where('amount_paise', -$line->size())->whereDate('dated', '<=', $line->dated)->whereDate('dated', '>=', $line->dated->copy()->subDays(120))
            ->whereNotIn('id', BankMatch::live('BankLine')->select('subject_id'))->get()
            ->filter(fn (BankLine $paid): bool => $paid->party !== null && ($paid->party === $line->party || BankWords::hasName($line->words, $paid->party)))
            ->map(fn (BankLine $paid): Candidate => new Candidate('Refund', $paid->id, $line->means === Means::Refund, $this->days($line, $paid->dated), 'The same amount came back from the same side'))->all());
    }

    private function hasNumber(string $words, ?string $number): bool
    {
        $plain = fn (string $t): string => (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($t));

        return $number !== null && str_contains($plain($words), $plain($number));
    }

    /** @return array{0: string, 1: string} */
    private function around(BankLine $line, int $days): array
    {
        return [$line->dated->copy()->subDays($days)->toDateString(), $line->dated->copy()->addDays($days)->toDateString()];
    }

    private function days(BankLine $line, ?CarbonInterface $other): int
    {
        return $other === null ? 999 : (int) abs($line->dated->diffInDays($other));
    }

    /** A new bill, invoice or pay-back may belong to a line that waits. */
    public function sameAmount(int $paise): void
    {
        BankLine::query()->open()->whereIn('amount_paise', [$paise, -$paise])->orderBy('dated')->limit(50)->get()->each(fn (BankLine $line) => $this->run($line));
    }
}
