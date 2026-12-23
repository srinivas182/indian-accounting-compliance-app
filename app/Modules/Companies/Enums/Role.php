<?php

declare(strict_types=1);

namespace App\Modules\Companies\Enums;

enum Role: string
{
    case Owner = 'owner';
    case Accountant = 'accountant';
    case Staff = 'staff';
    case Ca = 'ca';
}
