<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Expenses\Models\Category;
use Carbon\CarbonImmutable;

/** Adds up the entries in groups that a person understands. An estimate until the CA has checked the month. */
final readonly class Profit
{
    private const NAMES = ['invoiced' => 'Invoices to customers', 'exchange' => 'Exchange rate difference', 'other' => 'Interest and other income', 'charges' => 'Bank charges on foreign money'];

    public function __construct(private Books $books, private CurrentMember $member) {}

    /** @return array{income: int, cost: int, profit: int, incomeRows: list<array{key: string, name: string, paise: int}>, costRows: list<array{key: string, name: string, paise: int}>} */
    public function of(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $entries = $this->books->between($from, $to);
        $names = $this->names();
        $rows = [[], []];

        foreach ($entries as $entry) {
            // Someone who may not see salaries gets one sum, so the profit is still right.
            $key = isset($names[$entry->key]) ? $entry->key : 'private';
            $rows[(int) $entry->isIncome][$key] = ($rows[(int) $entry->isIncome][$key] ?? 0) + $entry->paise;
        }

        $list = function (array $sums) use ($names): array {
            arsort($sums);

            return array_map(fn (string $key, int $paise): array => ['key' => $key, 'name' => $names[$key] ?? 'Other costs', 'paise' => $paise], array_map(strval(...), array_keys($sums)), $sums);
        };

        return ['income' => array_sum($rows[1]), 'cost' => array_sum($rows[0]), 'profit' => array_sum($rows[1]) - array_sum($rows[0]), 'incomeRows' => $list($rows[1]), 'costRows' => $list($rows[0])];
    }

    /** @return list<array{month: string, name: string, income: int, cost: int}> oldest first */
    public function months(int $count): array
    {
        $first = CarbonImmutable::now('Asia/Kolkata')->startOfMonth()->subMonths($count - 1);
        $sums = [];

        foreach ($this->books->between($first, $first->addMonths($count - 1)->endOfMonth()) as $entry) {
            $key = $entry->day->format('Y-m').($entry->isIncome ? 'income' : 'cost');
            $sums[$key] = ($sums[$key] ?? 0) + $entry->paise;
        }

        return array_map(function (int $n) use ($first, $sums): array {
            $month = $first->addMonths($n);
            $key = $month->format('Y-m');

            return ['month' => $key, 'name' => $month->format('M'), 'income' => $sums["{$key}income"] ?? 0, 'cost' => $sums["{$key}cost"] ?? 0];
        }, range(0, $count - 1));
    }

    /** @return list<Entry>|null the entries behind one row, or null when this person may not see them */
    public function why(string $key, CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        if (! isset($this->names()[$key])) {
            return null;
        }

        $entries = array_values(array_filter($this->books->between($from, $to), fn (Entry $e): bool => $e->key === $key));
        usort($entries, fn (Entry $a, Entry $b): int => $b->day <=> $a->day);

        return $entries;
    }

    public function name(string $key): string
    {
        return $this->names()[$key] ?? 'Other costs';
    }

    /** @return array<string, string> */
    private function names(): array
    {
        /** @var array<string, string> $categories */
        $categories = Category::query()->when(! $this->member->may(Ability::SeeSalaries), fn ($q) => $q->where('is_private', false))->pluck('name', 'id')->all();

        return [...self::NAMES, ...$categories];
    }
}
