<?php

declare(strict_types=1);

namespace App\Modules\Bank\Reading;

final readonly class StatementRow
{
    public function __construct(public string $dated, public string $words, public ?string $reference, public int $amountPaise, public ?int $balancePaise) {}
}
