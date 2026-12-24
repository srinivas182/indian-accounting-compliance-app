<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Models\Expense;

final readonly class Duplicate
{
    public function __construct(public Expense $older, public string $why) {}
}
