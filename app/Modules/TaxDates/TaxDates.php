<?php

declare(strict_types=1);

namespace App\Modules\TaxDates;

use App\Modules\Companies\Models\Company;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Settings\Settings;
use App\Modules\TaxDates\Models\TaxDone;
use App\Support\Company\CompanyContext;
use App\Support\India\FiscalYear;
use Carbon\CarbonImmutable;

/**
 * The usual last days for taxes and returns, checked in December 2026. The government moves them sometimes, so the
 * page always says to confirm with the CA. The app reminds. It does not file.
 *
 * @phpstan-type TaxDate array{id: string, title: string, about: string, due: string, days: int, done: bool}
 */
final readonly class TaxDates
{
    /** States where a quarterly GSTR-3B is due on the 22nd. All others have the 24th. */
    private const BY_22 = ['22', '23', '24', '26', '27', '29', '30', '31', '32', '33', '34', '35', '36', '37'];

    public function __construct(private Settings $settings, private CompanyContext $context) {}

    /**
     * From the month the company joined. What came before was not our work.
     *
     * @return list<TaxDate> the oldest first
     */
    public function around(int $daysBack = 60, int $daysAhead = 60): array
    {
        $company = Company::query()->findOrFail($this->context->requireCompanyId());
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $from = max($today->subDays($daysBack)->toDateString(), CarbonImmutable::parse($company->created_at)->toDateString());
        $to = $today->addDays($daysAhead)->toDateString();
        $done = TaxDone::query()->pluck('what')->flip();
        $list = [];

        // "Month" is the month the tax is for. The due day comes later.
        for ($month = $today->startOfMonth()->subMonths(6); $month->lte($today->addDays($daysAhead)); $month = $month->addMonth()) {
            foreach ($this->for($company, $month) as [$id, $title, $about, $due]) {
                $day = $due->toDateString();

                if ($day >= $from && $day <= $to) {
                    $list[] = ['id' => $id, 'title' => $title, 'about' => $about, 'due' => $day, 'days' => (int) $today->diffInDays(CarbonImmutable::parse($day, 'Asia/Kolkata'), false), 'done' => $done->has($id)];
                }
            }
        }

        usort($list, fn (array $a, array $b): int => [$a['due'], $a['title']] <=> [$b['due'], $b['title']]);

        return $list;
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: CarbonImmutable}> */
    private function for(Company $company, CarbonImmutable $month): array
    {
        $key = $month->format('Y-m');
        $name = $month->format('F Y');
        $next = $month->addMonth();
        $isQuarterEnd = $month->month % 3 === 0;
        $quarter = $month->subMonths(2)->format('F').' to '.$name;
        $dates = [];

        if ($company->gstin !== null && $company->gst_kind === 'composition') {
            $isQuarterEnd && $dates[] = ["cmp08:{$key}", 'GST payment (CMP-08)', "For {$quarter}", $next->day(18)];
        } elseif ($company->gstin !== null && $this->settings->on('gst_quarterly')) {
            if ($isQuarterEnd) {
                $dates[] = ["gstr1:{$key}", 'Sales return (GSTR-1)', "For {$quarter}", $next->day(13)];
                $dates[] = ["gstr3b:{$key}", 'GST return and payment (GSTR-3B)', "For {$quarter}", $next->day(in_array($company->state_code, self::BY_22, true) ? 22 : 24)];
            } else {
                $dates[] = ["pmt06:{$key}", 'Monthly GST payment (PMT-06)', "For {$name}", $next->day(25)];
            }
        } elseif ($company->gstin !== null) {
            $dates[] = ["gstr1:{$key}", 'Sales return (GSTR-1)', "For {$name}", $next->day(11)];
            $dates[] = ["gstr3b:{$key}", 'GST return and payment (GSTR-3B)', "For {$name}", $next->day(20)];
        }

        if ($this->settings->on('cuts_tds')) {
            $dates[] = ["tds:{$key}", 'Pay the TDS you cut', "For {$name}", $month->month === 3 ? $next->day(30) : $next->day(7)];

            if ($isQuarterEnd) {
                $dates[] = ["tdsreturn:{$key}", 'TDS return (Form 138 and 140)', "For {$quarter}", $month->month === 3 ? $next->addMonth()->day(31) : $next->endOfMonth()];
            }
        }

        if ($this->settings->on('has_pf_esi')) {
            $dates[] = ["pfesi:{$key}", 'PF and ESI', "For {$name}", $next->day(15)];
        }

        if ($this->settings->on('pays_advance_tax') && $isQuarterEnd) {
            $part = [6 => '15%', 9 => '45%', 12 => '75%', 3 => '100%'][$month->month];
            $dates[] = ["advance:{$key}", 'Advance income tax', "{$part} of the year's tax, in total", $month->day(15)];
        }

        if ($month->month === 3 && Customer::query()->where('country', '!=', 'IN')->exists()) {
            $dates[] = ["lut:{$key}", 'New LUT for exports', 'For the year from '.FiscalYear::of($next)->first()->format('j F Y'), $month->endOfMonth()];
        }

        return $dates;
    }
}
