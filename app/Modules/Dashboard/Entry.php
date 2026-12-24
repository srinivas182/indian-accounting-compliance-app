<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use Carbon\CarbonImmutable;

/** One part of the profit. "key" is a category ID, or a word such as "invoiced". */
final readonly class Entry
{
    public function __construct(public bool $isIncome, public string $key, public int $paise, public CarbonImmutable $day, public string $title, public string $note, public string $path) {}
}
