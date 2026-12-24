<?php

declare(strict_types=1);

namespace App\Modules\Review;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Dashboard\Books;
use App\Modules\Expenses\Models\Category;
use App\Modules\Salaries\Models\SalarySheet;
use Carbon\CarbonImmutable;

/** Each group of costs beside its usual month. Only the company's own past is used. */
final readonly class SpendingHealth
{
    /** Small changes are not worth a look. */
    private const SMALL_PAISE = 100_000;

    public function __construct(private Books $books, private CurrentMember $member) {}

    /** @return list<array{group: string, paise: int, usualPaise: int|null, share: int|null, perPersonPaise: int|null, state: 'healthy'|'watch'|'check'|'new'}> the largest first */
    public function for(CarbonImmutable $month): array
    {
        $month = $month->startOfMonth();
        $groups = [];

        foreach (Category::query()->get(['id', 'group', 'is_private']) as $category) {
            $groups[$category->id] = $category->is_private && ! $this->member->may(Ability::SeeSalaries) ? 'Other costs' : $category->group;
        }

        $now = [];
        $before = [];
        $income = 0;
        $months = [];

        foreach ($this->books->between($month->subMonths(3), $month->endOfMonth()) as $entry) {
            $key = $entry->day->format('Y-m');

            if ($entry->isIncome) {
                $income += $key === $month->format('Y-m') ? $entry->paise : 0;

                continue;
            }

            $group = $groups[$entry->key] ?? 'Finance and tax';

            if ($key === $month->format('Y-m')) {
                $now[$group] = ($now[$group] ?? 0) + $entry->paise;
            } else {
                $before[$group][$key] = ($before[$group][$key] ?? 0) + $entry->paise;
                $months[$key] = true;
            }
        }

        $people = SalarySheet::query()->whereNull('removed_at')->whereDate('month', '<=', $month)->orderByDesc('month')->first()?->people;
        arsort($now);

        return array_map(function (string $group, int $paise) use ($before, $months, $income, $people): array {
            $past = array_values(array_pad($before[$group] ?? [], count($months), 0));
            sort($past);
            $usual = count($months) < 2 ? null : $past[intdiv(count($past), 2)];

            return [
                'group' => $group, 'paise' => $paise, 'usualPaise' => $usual, 'share' => $income <= 0 ? null : intdiv($paise * 100, $income), 'perPersonPaise' => $people === null || $people === 0 ? null : intdiv($paise, $people),
                'state' => match (true) {
                    $usual === null, $paise - $usual < self::SMALL_PAISE, $paise * 100 <= $usual * 115 => 'healthy', $usual === 0 => 'new', $paise * 100 <= $usual * 150 => 'watch', default => 'check',
                },
            ];
        }, array_keys($now), $now);
    }
}
