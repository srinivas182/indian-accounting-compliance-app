<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Modules\Bank\Enums\Means;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\BankMatch;
use App\Modules\Companies\Models\Company;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\Receipt;
use App\Support\Company\CompanyContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Every entry that makes the profit, for a period. The totals, the chart and "Why?" all add up this one list,
 * so a number and its explanation can never differ.
 *
 * Income is counted on the invoice date, and costs on the day of the expense. GST we can claim back is not a cost.
 * Loans, own transfers, the owner's money and tax payments are neither. Equipment is spread over three years.
 *
 * ponytail: adds up in PHP. Move the sums to SQL when a company has more than about 50,000 entries a year.
 */
final readonly class Books
{
    public const EQUIPMENT_MONTHS = 36;

    /** GST on these can usually not be claimed. For the CA to confirm. */
    private const NO_CREDIT = ['staff_meals', 'customer_meals', 'tea', 'travel_food', 'gifts', 'staff_insurance', 'vehicles'];

    public function __construct(private CompanyContext $context) {}

    /** @return list<Entry> */
    public function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [...$this->invoices($from, $to), ...$this->receipts($from, $to), ...$this->otherIncome($from, $to), ...$this->costs($from, $to), ...$this->equipment($from, $to)];
    }

    /** @return list<Entry> */
    private function invoices(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(Invoice::query()->final()->with('customer')->whereBetween('dated', $this->days($from, $to))->get()->map(function (Invoice $i): Entry {
            $paise = Money::share($i->net, $i->inr_rate_micros, 1_000_000);

            return new Entry(true, 'invoiced', $i->kind === 'credit_note' ? -$paise : $paise, CarbonImmutable::parse($i->dated), $i->customer->name, (string) $i->number, "/invoices/{$i->id}");
        })->all());
    }

    /**
     * What the rate and the bank changed after a foreign invoice was made.
     *
     * @return list<Entry>
     */
    private function receipts(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $entries = [];

        foreach (Receipt::query()->with('invoice.customer')->whereNull('cancelled_at')->whereBetween('dated', $this->days($from, $to))->where(fn (Builder $q) => $q->where('exchange_paise', '!=', 0)->orWhere('charges_paise', '>', 0))->get() as $r) {
            $day = CarbonImmutable::parse($r->dated);
            $r->exchange_paise === 0 || $entries[] = new Entry(true, 'exchange', $r->exchange_paise, $day, $r->invoice->customer->name, (string) $r->invoice->number, "/invoices/{$r->invoice_id}");
            $r->charges_paise > 0 && $entries[] = new Entry(false, 'charges', $r->charges_paise, $day, $r->invoice->customer->name, (string) $r->invoice->number, "/invoices/{$r->invoice_id}");
        }

        return $entries;
    }

    /** @return list<Entry> */
    private function otherIncome(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(BankLine::query()->where('state', 'done')->where('amount_paise', '>', 0)->whereIn('means', [Means::Interest, Means::OtherIncome])->whereBetween('dated', $this->days($from, $to))->get()
            ->map(fn (BankLine $l): Entry => $this->line($l, true, 'other', $l->amount_paise))->all());
    }

    /** @return list<Entry> */
    private function costs(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $entries = [];

        foreach ($this->expenses('expense')->whereBetween('spent_on', $this->days($from, $to))->get() as $e) {
            $entries[] = $this->expense($e, $this->withoutGst($e), CarbonImmutable::parse($e->spent_on));
        }

        foreach ($this->lines('expense')->whereBetween('dated', $this->days($from, $to))->get() as $l) {
            // A refund came in, so it makes the cost smaller.
            $entries[] = $this->line($l, false, (string) $l->category_id, -$l->amount_paise);
        }

        return $entries;
    }

    /**
     * One part for each month of use.
     *
     * @return list<Entry>
     */
    private function equipment(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $since = [$from->startOfMonth()->subMonths(self::EQUIPMENT_MONTHS - 1)->toDateString(), $to->toDateString()];
        $entries = [];

        foreach ($this->expenses('equipment')->whereBetween('spent_on', $since)->get() as $e) {
            foreach ($this->months(CarbonImmutable::parse($e->spent_on), $this->withoutGst($e), $from, $to) as [$day, $paise]) {
                $entries[] = $this->expense($e, $paise, $day, 'one month of 36');
            }
        }

        foreach ($this->lines('equipment')->whereBetween('dated', $since)->get() as $l) {
            foreach ($this->months(CarbonImmutable::parse($l->dated), -$l->amount_paise, $from, $to) as [$day, $paise]) {
                $entries[] = $this->line($l, false, (string) $l->category_id, $paise, $day);
            }
        }

        return $entries;
    }

    /** @return list<array{0: CarbonImmutable, 1: int}> the parts together are exactly the price */
    private function months(CarbonImmutable $bought, int $paise, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $parts = [];

        for ($n = 0; $n < self::EQUIPMENT_MONTHS; $n++) {
            $day = $n === 0 ? $bought : $bought->startOfMonth()->addMonths($n);

            if ($day->betweenIncluded($from->startOfDay(), $to->endOfDay())) {
                $parts[] = [$day, Money::share($paise, $n + 1, self::EQUIPMENT_MONTHS) - Money::share($paise, $n, self::EQUIPMENT_MONTHS)];
            }
        }

        return $parts;
    }

    /** @return Builder<Expense> */
    private function expenses(string $kind): Builder
    {
        return Expense::query()->counted()->with('payee', 'category')->whereIn('category_id', Category::query()->where('kind', $kind)->select('id'));
    }

    /**
     * Bank lines that are a cost by themselves: salaries, charges, interest, and refunds. Lines with an expense are counted there.
     *
     * @return Builder<BankLine>
     */
    private function lines(string $kind): Builder
    {
        return BankLine::query()->where('state', 'done')->whereIn('means', [Means::Cost, Means::Refund])->whereIn('category_id', Category::query()->where('kind', $kind)->select('id'))
            ->whereNotIn('id', BankMatch::live('Expense')->select('bank_line_id'));
    }

    private function withoutGst(Expense $e): int
    {
        $claims = $e->gst_paise !== null && $e->bill_id !== null && ! in_array($e->category?->code, self::NO_CREDIT, true) && $this->claimsGst();

        return (int) $e->amount_paise - ($claims ? (int) $e->gst_paise : 0);
    }

    private function claimsGst(): bool
    {
        return once(fn (): bool => Company::query()->whereKey($this->context->requireCompanyId())->whereNotNull('gstin')->where('gst_kind', 'regular')->exists());
    }

    private function expense(Expense $e, int $paise, CarbonImmutable $day, ?string $note = null): Entry
    {
        return new Entry(false, (string) $e->category_id, $paise, $day, $e->payee->name ?? 'Expense', $note ?? (string) $e->purpose, "/expenses/{$e->id}");
    }

    private function line(BankLine $l, bool $isIncome, string $key, int $paise, ?CarbonImmutable $day = null): Entry
    {
        return new Entry($isIncome, $key, $paise, $day ?? CarbonImmutable::parse($l->dated), $l->party === null ? Str::limit($l->words, 50) : Str::title($l->party), 'From the bank statement', "/bank/lines/{$l->id}");
    }

    /** @return array{0: string, 1: string} */
    private function days(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [$from->toDateString(), $to->toDateString()];
    }
}
