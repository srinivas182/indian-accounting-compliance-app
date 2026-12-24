<?php

declare(strict_types=1);

namespace App\Modules\Review;

use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\MoneyAccount;
use App\Modules\Bank\Models\Statement;
use App\Modules\Dashboard\Books;
use App\Modules\Dashboard\Entry;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Months\MonthCheck;
use App\Modules\Settings\Settings;
use App\Modules\TaxDates\TaxDates;
use Carbon\CarbonImmutable;

/**
 * A score out of 100 from five parts of 20 points. Fixed rules, no AI, and every part says how it was made.
 * It compares a company only with itself. A part without enough data is left out, and the rest is scaled to 100.
 *
 * The limits are a first proposal. The CA has to agree with them.
 *
 * @phpstan-type Part array{id: string, title: string, points: int|null, how: string, better: string|null, path: string}
 */
final readonly class FinancialIq
{
    private const LEAST_PARTS = 3;

    public function __construct(private Books $books, private MonthCheck $check, private TaxDates $taxDates, private Settings $settings) {}

    /** @return array{score: int|null, words: string, parts: list<Part>} for one month that is over */
    public function for(CarbonImmutable $month): array
    {
        $month = $month->startOfMonth();
        $parts = [$this->cash($month), $this->customers($month), $this->spending($month), $this->papers($month), $this->taxes($month)];
        $known = array_filter(array_column($parts, 'points'), is_int(...));
        $score = count($known) < self::LEAST_PARTS ? null : (int) round(array_sum($known) * 5 / count($known));

        return ['score' => $score, 'words' => match (true) {
            $score === null => 'Not enough data yet', $score >= 80 => 'Healthy', $score >= 60 => 'Fair', default => 'Needs work',
        }, 'parts' => $parts];
    }

    /** @return Part */
    private function cash(CarbonImmutable $month): array
    {
        $bank = null;

        foreach (MoneyAccount::query()->where('kind', 'bank')->get() as $account) {
            $last = Statement::query()->where('account_id', $account->id)->where('status', 'added')->whereNotNull('closing_paise')->whereDate('from_day', '<=', $month->endOfMonth())->orderByDesc('to_day')->first();

            if ($last === null) {
                continue;
            }

            // The balance on the last line of that month. A statement can go on after it.
            $line = BankLine::query()->where('statement_id', $last->id)->whereNotNull('balance_paise')->whereDate('dated', '<=', $month->endOfMonth())->orderByDesc('dated')->orderByDesc('position')->first();
            $bank = ($bank ?? 0) + (int) ($line->balance_paise ?? $last->closing_paise);
        }

        $cost = $this->costs($month->subMonths(2), $month) / 3;
        $months = $bank === null || $cost <= 0 ? null : max(0, $bank / $cost);

        return $this->part('cash', 'Cash safety', match (true) {
            $months === null => null, $months >= 6 => 20, $months >= 3 => 15, $months >= 1 => 8, default => 2,
        }, $months === null ? 'We need a bank statement with balances.' : 'Your bank money covers about '.round($months, 1).' months of costs.', 'Six months is safe. Collect from late customers first.', '/invoices');
    }

    /** @return Part */
    private function customers(CarbonImmutable $month): array
    {
        $sales = [];

        foreach (Invoice::query()->final()->whereBetween('dated', [$month->subMonths(11)->toDateString(), $month->endOfMonth()->toDateString()])->get(['id', 'customer_id', 'kind', 'net', 'inr_rate_micros']) as $i) {
            $sales[$i->customer_id] = ($sales[$i->customer_id] ?? 0) + ($i->kind === 'credit_note' ? -1 : 1) * intdiv($i->net * $i->inr_rate_micros, 1_000_000);
        }

        $all = array_sum($sales);
        $share = $all <= 0 || $sales === [] ? null : intdiv(max($sales) * 100, $all);
        $name = $share === null ? '' : Customer::query()->whereKey((string) array_search(max($sales), $sales, true))->value('name');

        return $this->part('customers', 'Customer spread', match (true) {
            $share === null => null, $share < 30 => 20, $share < 50 => 14, $share < 70 => 8, default => 3,
        }, $share === null ? 'We need your invoices.' : "{$name} brings {$share}% of your sales.", 'Below 30% you can lose one customer and go on.', '/invoices/customers');
    }

    /** @return Part */
    private function spending(CarbonImmutable $month): array
    {
        $before = array_values(array_filter(array_map(fn (int $n): int => $this->costs($month->subMonths($n), $month->subMonths($n)), [1, 2, 3])));
        $usual = count($before) < 2 ? null : intdiv(array_sum($before), count($before));
        $now = $this->costs($month, $month);
        $percent = $usual === null || $usual <= 0 ? null : intdiv($now * 100, $usual);

        return $this->part('spending', 'Spending', match (true) {
            $percent === null => null, $percent <= 105 => 20, $percent <= 120 => 14, $percent <= 150 => 8, default => 3,
        }, $percent === null ? 'We need three months to compare.' : ($percent === 100 ? 'You spent the same as usual.' : 'You spent '.abs($percent - 100).'% '.($percent > 100 ? 'more' : 'less').' than in the months before.'), 'See which costs went up below.', "/profit?period={$month->format('Y-m')}");
    }

    /** @return Part */
    private function papers(CarbonImmutable $month): array
    {
        $days = [$month->toDateString(), $month->endOfMonth()->toDateString()];
        $expenses = Expense::query()->counted()->whereBetween('spent_on', $days)->where('paid_from', '!=', PaidFrom::NotPaid)->count();
        $lines = BankLine::query()->whereBetween('dated', $days)->count();
        $missing = $this->check->withoutProof($days)->count() + BankLine::query()->open()->whereBetween('dated', $days)->count();
        $all = $expenses + $lines;
        $percent = $all === 0 ? null : intdiv(($all - $missing) * 100, $all);

        return $this->part('papers', 'Papers', $percent === null ? null : intdiv($percent * 20, 100), $percent === null ? 'Nothing was added for this month.' : "{$percent}% of your entries have proof and an answer.", 'Add the missing bills, or say why there is none.', "/close?month={$month->format('Y-m')}");
    }

    /** @return Part */
    private function taxes(CarbonImmutable $month): array
    {
        $late = count(array_filter($this->taxDates->around(60, 0), fn (array $d): bool => ! $d['done'] && $d['days'] < 0));
        $until = $this->settings->text('lut_until');
        $noLut = Customer::query()->where('country', '!=', 'IN')->exists() && ($until === '' || $until < now('Asia/Kolkata')->toDateString());
        $fira = array_column($this->check->for($month), 'count', 'id')['fira'] ?? 0;
        $problems = array_filter([$late === 0 ? null : ($late === 1 ? 'one tax date is late' : "{$late} tax dates are late"), $noLut ? 'there is no valid LUT' : null, $fira === 0 ? null : ($fira === 1 ? 'one bank certificate is missing' : "{$fira} bank certificates are missing")]);

        return $this->part('taxes', 'Tax readiness', max(0, 20 - 7 * $late - ($noLut ? 7 : 0) - ($fira > 0 ? 3 : 0)), $problems === [] ? 'Nothing is late or missing.' : ucfirst(implode(', and ', $problems)).'.', 'Mark what is filed as done, and add what is missing.', '/close/tax-dates');
    }

    private function costs(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return array_sum(array_map(fn (Entry $e): int => $e->isIncome ? 0 : $e->paise, $this->books->between($from->startOfMonth(), $to->endOfMonth())));
    }

    /** @return Part */
    private function part(string $id, string $title, ?int $points, string $how, string $better, string $path): array
    {
        return ['id' => $id, 'title' => $title, 'points' => $points, 'how' => $how, 'better' => $points !== null && $points < 20 ? $better : null, 'path' => $path];
    }
}
