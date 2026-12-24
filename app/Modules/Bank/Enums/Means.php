<?php

declare(strict_types=1);

namespace App\Modules\Bank\Enums;

/** What a bank line is. Only Cost, Tax and Interest paid are spending. Only Sale, Interest and OtherIncome are income. */
enum Means: string
{
    case Cost = 'cost';
    case Tax = 'tax';
    case Sale = 'sale';
    case Refund = 'refund';
    case Transfer = 'transfer';
    case Loan = 'loan';
    case Owner = 'owner';
    case Staff = 'staff';
    case Interest = 'interest';
    case OtherIncome = 'other_income';

    public function label(): string
    {
        return match ($this) {
            self::Cost => 'Business cost',
            self::Tax => 'Tax payment',
            self::Sale => 'A customer paid',
            self::Refund => 'Refund',
            self::Transfer => 'Between our own accounts',
            self::Loan => 'Loan',
            self::Owner => 'Owner\'s money',
            self::Staff => 'Money for staff',
            self::Interest => 'Interest from the bank',
            self::OtherIncome => 'Other income',
        };
    }

    /** @return list<self> what a person can choose for money that came in */
    public static function forMoneyIn(): array
    {
        return [self::Sale, self::Refund, self::Transfer, self::Loan, self::Owner, self::Interest, self::OtherIncome];
    }
}
