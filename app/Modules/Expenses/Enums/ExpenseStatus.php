<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Enums;

enum ExpenseStatus: string
{
    case Draft = 'draft';
    case Waiting = 'waiting';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
