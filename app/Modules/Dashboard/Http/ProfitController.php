<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Http;

use App\Modules\Dashboard\Cash;
use App\Modules\Dashboard\Entry;
use App\Modules\Dashboard\Profit;
use App\Support\Files\CsvDownload;
use App\Support\India\FiscalYear;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ProfitController
{
    public function __construct(private Profit $profit) {}

    public function show(Request $request, Cash $cash): Response
    {
        [$from, $to, $period, $name] = $this->period($request);
        $isYear = str_starts_with($period, 'y');
        $key = $request->string('why')->toString();
        $entries = $key === '' ? null : $this->profit->why($key, $from, $to);
        abort_if($key !== '' && $entries === null, 403);
        $before = $isYear ? $from->subYear() : $from->subMonth();
        $after = $isYear ? $from->addYear() : $from->addMonth();

        return Inertia::render('dashboard/profit', [
            'period' => $period, 'name' => $name,
            'before' => $isYear ? 'y'.$before->year : $before->format('Y-m'),
            'after' => $after->isFuture() ? null : ($isYear ? 'y'.$after->year : $after->format('Y-m')),
            'month' => $to->min(now('Asia/Kolkata'))->format('Y-m'), 'year' => 'y'.FiscalYear::of($from)->starts, 'isYear' => $isYear,
            'result' => $this->profit->of($from, $to),
            'unexplained' => $cash->unexplained($from, $to),
            'why' => $entries === null ? null : [
                'name' => $this->profit->name($key), 'paise' => array_sum(array_map(fn (Entry $e): int => $e->paise, $entries)), 'more' => max(0, count($entries) - 200),
                'entries' => array_map(fn (Entry $e): array => ['title' => $e->title, 'note' => $e->note, 'day' => $e->day->format('j M Y'), 'paise' => $e->paise, 'path' => $e->path], array_slice($entries, 0, 200)),
            ],
        ]);
    }

    public function download(Request $request, CsvDownload $csv): StreamedResponse
    {
        [$from, $to, $period] = $this->period($request);
        $result = $this->profit->of($from, $to);

        return $csv->send("estimated-profit-{$period}.csv", ['Part', 'Name', 'Rupees'], fn (): array => [
            ...array_map(fn (array $r): array => ['Income', $r['name'], CsvDownload::rupees($r['paise'])], $result['incomeRows']),
            ...array_map(fn (array $r): array => ['Cost', $r['name'], CsvDownload::rupees($r['paise'])], $result['costRows']),
            ['Estimated profit', '', CsvDownload::rupees($result['profit'])],
        ]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string, 3: string} "2026-12" is a month, "y2026" the year from April 2026 */
    private function period(Request $request): array
    {
        $asked = $request->string('period')->toString();

        if (preg_match('/^y(20\d{2})$/', $asked, $m) === 1) {
            $year = FiscalYear::of(CarbonImmutable::parse("{$m[1]}-06-01"));

            return [$year->first(), $year->last(), $asked, $year->name()];
        }

        $month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $asked) === 1 ? CarbonImmutable::parse("{$asked}-01") : CarbonImmutable::parse(now('Asia/Kolkata')->format('Y-m-01'));

        return [$month, $month->endOfMonth(), $month->format('Y-m'), $month->format('F Y')];
    }
}
