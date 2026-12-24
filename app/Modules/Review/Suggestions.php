<?php

declare(strict_types=1);

namespace App\Modules\Review;

use App\Modules\Documents\Models\Document;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Invoices\Support\Receivables;
use App\Modules\Review\Models\Dismissed;
use App\Modules\Settings\Settings;
use App\Support\Money\Rupees;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Ideas from the company's own entries, once a month. Fixed rules. Each gives the figure, why it matters, the entries and one action.
 * Tax points are questions for the CA, never advice.
 *
 * @phpstan-type Suggestion array{id: string, title: string, detail: string, paise: int|null, path: string, button: string, askCa: string|null}
 */
final readonly class Suggestions
{
    public function __construct(private SpendingHealth $health, private Settings $settings) {}

    /** @return list<Suggestion> */
    public function for(CarbonImmutable $month): array
    {
        $month = $month->startOfMonth();
        $gone = Dismissed::query()->pluck('what')->flip();
        // The most useful first: the page shows three.
        $all = [...$this->costsUp($month), ...$this->slowCustomers(), ...$this->paidPeople($month), ...$this->foreignBills($month), ...$this->newEachMonth($month), ...$this->noBills($month), ...$this->lostGst($month), ...$this->largeOther($month)];

        return array_values(array_filter($all, fn (array $s): bool => ! $gone->has($s['id'])));
    }

    /** @return list<Suggestion> */
    private function costsUp(CarbonImmutable $month): array
    {
        $list = [];

        foreach ($this->health->for($month) as $g) {
            if ($g['state'] === 'check' && $g['usualPaise'] !== null) {
                $list[] = $this->make("up:{$g['group']}:{$month->format('Y-m')}", "{$g['group']} cost more than usual", Rupees::format($g['paise']).' in '.$month->format('F').', and usually '.Rupees::format($g['usualPaise']).'.', $g['paise'] - $g['usualPaise'], "/profit?period={$month->format('Y-m')}", 'See the costs');
            }
        }

        return $list;
    }

    /**
     * Paid in each of the last three months and never before: a new subscription, or a new habit.
     *
     * @return list<Suggestion>
     */
    private function newEachMonth(CarbonImmutable $month): array
    {
        $rows = Expense::query()->counted()->with('payee')->whereNotNull('payee_id')->where('spent_on', '>=', $month->subMonths(2)->toDateString())->where('spent_on', '<=', $month->endOfMonth()->toDateString())
            ->whereNotIn('category_id', $this->category(['taxi', 'staff_meals', 'tea', 'fuel', 'parking', 'pantry', 'salaries', 'bonus', 'freelancers']))->get()->groupBy('payee_id');
        $list = [];

        // Without older entries everything looks new.
        if (Expense::query()->counted()->where('spent_on', '<', $month->subMonths(2)->toDateString())->doesntExist()) {
            return [];
        }

        foreach ($rows as $payeeId => $expenses) {
            $isNew = Expense::query()->counted()->where('payee_id', $payeeId)->where('spent_on', '<', $month->subMonths(2)->toDateString())->doesntExist();

            if ($isNew && $expenses->map(fn (Expense $e): ?string => $e->spent_on?->format('Y-m'))->unique()->count() === 3) {
                $average = intdiv((int) $expenses->sum('amount_paise'), 3);
                $name = $expenses->first()?->payee?->name;
                $list[] = $this->make("new:{$payeeId}", "{$name} is a new cost each month", 'About '.Rupees::format(intdiv($average, 100) * 100).' a month, or '.Rupees::format(intdiv($average * 12, 100) * 100).' a year. Do you still need it?', $average, '/expenses?search='.rawurlencode((string) $name), 'See the payments');
            }
        }

        return $list;
    }

    /** @return list<Suggestion> */
    private function noBills(CarbonImmutable $month): array
    {
        $rows = array_filter($this->byPayee($month, fn (Builder $q) => $q->whereNull('bill_id')->whereNotIn('category_id', $this->category(['taxi', 'parking', 'salaries', 'bonus', 'bank_charges']))), fn (array $r): bool => $r['times'] >= 3);

        if ($rows === []) {
            return [];
        }

        // One idea for all of them. Eight ideas that say the same are not read.
        $first = array_values($rows)[0]['name'];
        $count = count($rows);
        $names = implode(', ', array_slice(array_column($rows, 'name'), 0, 3)).($count > 3 ? ' and '.($count - 3).' more' : '');

        return [$this->make("nobill:{$month->format('Y-m')}", $count === 1 ? "{$first} gives no bill" : "{$count} regular shops give no bill", ($count === 1 ? "{$rows[array_key_first($rows)]['times']} payments in 3 months without a bill." : "{$names}, in 3 months.").' Ask for bills. They are better proof than vouchers.', array_sum(array_column($rows, 'paise')), $count === 1 ? '/expenses?search='.rawurlencode($first) : "/expenses?month={$month->format('Y-m')}", 'See the payments')];
    }

    /** @return list<Suggestion> */
    private function paidPeople(CarbonImmutable $month): array
    {
        if ($this->settings->on('cuts_tds')) {
            return [];
        }

        $rows = $this->byPayee($month, fn (Builder $q) => $q->whereIn('category_id', $this->category(['freelancers', 'consultants', 'legal', 'rent', 'commission', 'ca_fees'])));

        if ($rows === []) {
            return [];
        }

        $names = implode(', ', array_slice(array_column($rows, 'name'), 0, 3));
        $sum = array_sum(array_column($rows, 'paise'));

        return [$this->make('tds', 'Should you cut TDS?', "You paid {$names} ".Rupees::format($sum).' in 3 months. For some payments, tax must be cut first.', $sum, '/settings/taxes', 'Open tax settings', "In the last 3 months we paid {$names} ".Rupees::format($sum).' in total. Do we have to cut TDS from these payments?')];
    }

    /** @return list<Suggestion> */
    private function foreignBills(CarbonImmutable $month): array
    {
        $bills = Expense::query()->counted()->with('payee')->whereBetween('spent_on', [$month->subMonths(2)->toDateString(), $month->endOfMonth()->toDateString()])
            ->whereIn('bill_id', Document::query()->whereRaw("facts->>'currency' is not null and facts->>'currency' <> 'INR'")->select('id'))->get();

        if ($bills->isEmpty()) {
            return [];
        }

        $names = $bills->map(fn (Expense $e): string => $e->payee->name ?? '')->unique()->take(3)->implode(', ');
        $sum = (int) $bills->sum('amount_paise');

        return [$this->make('foreign', 'You buy services from abroad', "{$names}: ".Rupees::format($sum).' in 3 months. You may have to pay GST on these yourself.', $sum, '/expenses?search='.rawurlencode((string) $bills->first()->payee?->name), 'See the bills', "We paid {$names} ".Rupees::format($sum).' in 3 months for services from abroad. Do we have to pay GST under reverse charge, make self-invoices, or cut TDS?')];
    }

    /** @return list<Suggestion> */
    private function lostGst(CarbonImmutable $month): array
    {
        $rows = Expense::query()->counted()->with('payee', 'bill')->whereBetween('spent_on', [$month->toDateString(), $month->endOfMonth()->toDateString()])->whereNotNull('bill_id')->where('gst_paise', '>', 0)->get()
            ->filter(fn (Expense $e): bool => $e->bill !== null && $e->bill->billFacts()->buyerGstin === null && $e->bill->facts !== null);
        $sum = (int) $rows->sum('gst_paise');

        return $sum < 50_000 ? [] : [$this->make("gst:{$month->format('Y-m')}", 'GST you may lose', $rows->count().' bills do not show your GST number. Ask the shops to print it, or the credit can be refused.', $sum, "/expenses?month={$month->format('Y-m')}", 'See the bills')];
    }

    /** @return list<Suggestion> */
    private function largeOther(CarbonImmutable $month): array
    {
        $in = fn (Builder $q): Builder => $q->whereBetween('spent_on', [$month->toDateString(), $month->endOfMonth()->toDateString()]);
        $all = (int) Expense::query()->counted()->tap($in)->sum('amount_paise');
        $other = (int) Expense::query()->counted()->tap($in)->whereIn('category_id', $this->category(['other']))->sum('amount_paise');

        return $all === 0 || $other * 10 < $all ? [] : [$this->make("other:{$month->format('Y-m')}", '“Other” is too large', intdiv($other * 100, $all).'% of your costs are in “Other”. Move them, or add a category of your own.', $other, '/settings/categories', 'Open categories')];
    }

    /** @return list<Suggestion> */
    private function slowCustomers(): array
    {
        $late = [];

        foreach (Receivables::open() as $o) {
            if ($o['lateDays'] > 0) {
                $id = $o['invoice']->customer_id;
                $late[$id] = ['name' => $o['invoice']->customer->name, 'count' => ($late[$id]['count'] ?? 0) + 1, 'paise' => ($late[$id]['paise'] ?? 0) + $o['leftPaise']];
            }
        }

        return array_map(fn (string $id, array $c): array => $this->make("slow:{$id}", "{$c['name']} pays late again and again", "{$c['count']} invoices are late. Ask for part of the money before you start the next work.", $c['paise'], '/invoices', 'See invoices'), array_keys($few = array_filter($late, fn (array $c): bool => $c['count'] >= 2)), $few);
    }

    /**
     * @param  callable(Builder<Expense>): mixed  $only
     * @return array<string, array{name: string, times: int, paise: int}> for the last three months
     */
    private function byPayee(CarbonImmutable $month, callable $only): array
    {
        $query = Expense::query()->counted()->with('payee')->whereNotNull('payee_id')->whereBetween('spent_on', [$month->subMonths(2)->toDateString(), $month->endOfMonth()->toDateString()]);
        $only($query);

        return $query->get()->groupBy('payee_id')->map(fn (Collection $of): array => ['name' => (string) $of->first()?->payee?->name, 'times' => $of->count(), 'paise' => (int) $of->sum('amount_paise')])->sortByDesc('paise')->all();
    }

    /**
     * @param  list<string>  $codes
     * @return Builder<Category>
     */
    private function category(array $codes): Builder
    {
        return Category::query()->whereIn('code', $codes)->select('id');
    }

    /** @return Suggestion */
    private function make(string $id, string $title, string $detail, ?int $paise, string $path, string $button, ?string $askCa = null): array
    {
        return ['id' => mb_substr($id, 0, 160), 'title' => $title, 'detail' => $detail, 'paise' => $paise, 'path' => $path, 'button' => $button, 'askCa' => $askCa];
    }
}
