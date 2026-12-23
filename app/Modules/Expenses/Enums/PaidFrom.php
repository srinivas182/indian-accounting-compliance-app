<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Enums;

enum PaidFrom: string
{
    case Own = 'own';
    case Company = 'company';
    case Advance = 'advance';
    case NotPaid = 'not_paid';

    public function label(): string
    {
        return match ($this) {
            self::Own => 'My own money',
            self::Company => 'Company card or UPI',
            self::Advance => 'Cash the company gave me',
            self::NotPaid => 'Not paid yet',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::Own => 'The company pays you back',
            self::Company => 'We match it with the statement',
            self::Advance => 'We take it off your advance',
            self::NotPaid => 'We remind you to pay it',
        };
    }
}
