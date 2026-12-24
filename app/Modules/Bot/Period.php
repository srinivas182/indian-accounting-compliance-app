<?php

declare(strict_types=1);

namespace App\Modules\Bot;

use App\Support\India\FiscalYear;
use Carbon\CarbonImmutable;

/** The time a question is about. "This month" when it names none. */
final readonly class Period
{
    private function __construct(private CarbonImmutable $from, private CarbonImmutable $to, public string $name) {}

    public static function in(string $text): self
    {
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $text = mb_strtolower($text);

        if (preg_match('/\b(today)\b/', $text) === 1) {
            return new self($today, $today, 'today');
        }

        if (preg_match('/\byesterday\b/', $text) === 1) {
            return new self($today->subDay(), $today->subDay(), 'yesterday');
        }

        if (preg_match('/\blast month\b/', $text) === 1) {
            $month = $today->startOfMonth()->subMonth();

            return new self($month, $month->endOfMonth(), 'last month');
        }

        if (preg_match('/\b(last|previous) (financial )?year\b/', $text) === 1) {
            $year = FiscalYear::of($today->subYear());

            return new self(CarbonImmutable::parse($year->first()), CarbonImmutable::parse($year->last()), "in {$year->name()}");
        }

        if (preg_match('/\b(this|financial|whole) year\b/', $text) === 1) {
            $year = FiscalYear::of($today);

            return new self(CarbonImmutable::parse($year->first()), $today, "this year, from {$year->first()->format('j F')}");
        }

        if (preg_match('/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\b\.?\s*(20\d{2})?/', $text, $m) === 1) {
            $month = CarbonImmutable::parse("1 {$m[1]} ".($m[2] ?? $today->year));
            // "November" asked in January means the one that is over.
            $month = ! isset($m[2]) && $month->gt($today) ? $month->subYear() : $month;

            return new self($month, $month->endOfMonth(), 'in '.$month->format('F Y'));
        }

        return new self($today->startOfMonth(), $today, 'this month');
    }

    /** @return array{0: string, 1: string} */
    public function days(): array
    {
        return [$this->from->toDateString(), $this->to->toDateString()];
    }

    public function month(): string
    {
        return $this->to->format('Y-m');
    }
}
