<?php

declare(strict_types=1);

namespace App\Modules\Bank\Reading;

/** What was read from a file, before anything is saved. */
final readonly class ReadStatement
{
    /**
     * @param  list<StatementRow>  $rows  oldest first
     * @param  list<string>  $problems  in plain words
     * @param  array<string, int|null>  $columns
     * @param  list<list<string>>  $sample  the first rows of the file, for choosing the columns by hand
     */
    public function __construct(public array $rows, public array $problems, public array $columns, public array $sample, public ?bool $balances) {}

    public function openingPaise(): ?int
    {
        $first = $this->rows[0] ?? null;

        return $first?->balancePaise === null ? null : $first->balancePaise - $first->amountPaise;
    }

    public function closingPaise(): ?int
    {
        return $this->rows === [] ? null : $this->rows[count($this->rows) - 1]->balancePaise;
    }

    public function isReadable(): bool
    {
        return $this->rows !== [];
    }
}
