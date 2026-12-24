<?php

declare(strict_types=1);

namespace App\Modules\Months;

use Carbon\CarbonInterface;
use DomainException;

final class MonthIsClosed extends DomainException
{
    public static function on(CarbonInterface $month): self
    {
        return new self("{$month->format('F Y')} is closed. Use a date in an open month, or ask your CA to open it again.");
    }
}
