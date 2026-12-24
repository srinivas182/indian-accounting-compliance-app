<?php

declare(strict_types=1);

namespace App\Support\India;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** April to March. */
final readonly class FiscalYear
{
    private function __construct(public int $starts) {}

    public static function of(DateTimeInterface $day): self
    {
        $year = (int) $day->format('Y');

        return new self((int) $day->format('n') >= 4 ? $year : $year - 1);
    }

    /** 26-27, as people write it in invoice numbers */
    public function short(): string
    {
        return sprintf('%02d-%02d', $this->starts % 100, ($this->starts + 1) % 100);
    }

    /** 2026-27 */
    public function name(): string
    {
        return sprintf('%d-%02d', $this->starts, ($this->starts + 1) % 100);
    }

    public function first(): CarbonImmutable
    {
        return CarbonImmutable::create($this->starts, 4, 1) ?? throw new \LogicException;
    }

    public function last(): CarbonImmutable
    {
        return CarbonImmutable::create($this->starts + 1, 3, 31) ?? throw new \LogicException;
    }
}
