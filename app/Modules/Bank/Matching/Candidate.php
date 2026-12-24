<?php

declare(strict_types=1);

namespace App\Modules\Bank\Matching;

final readonly class Candidate
{
    /** @param string $type Expense, Payback, Advance, Receipt, Invoice, BankLine or Refund */
    public function __construct(public string $type, public string $id, public bool $isClear, public int $days, public string $why, public ?int $tdsPaise = null) {}
}
