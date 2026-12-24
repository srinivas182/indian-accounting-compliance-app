<?php

declare(strict_types=1);

namespace App\Modules\Companies\Enums;

enum Role: string
{
    case Owner = 'owner';
    case Accountant = 'accountant';
    case Staff = 'staff';
    case Ca = 'ca';

    public function label(): string
    {
        return $this === self::Ca ? 'CA' : ucfirst($this->value);
    }

    /** One line that says what the person can do. */
    public function summary(): string
    {
        return match ($this) {
            self::Owner => 'Sees and does everything',
            self::Accountant => 'Bills, bank and invoices',
            self::Staff => 'Only their own expenses',
            self::Ca => 'Checks the books and downloads packs',
        };
    }

    /** @return list<Ability> always on for this role */
    public function abilities(): array
    {
        return match ($this) {
            self::Owner => Ability::cases(),
            self::Accountant => [Ability::AddExpenses, Ability::SeeAllExpenses, Ability::SeeInvoices, Ability::MakeInvoices, Ability::SeeBank, Ability::MatchBank, Ability::PayPeople, Ability::AskQuestions],
            self::Staff => [Ability::AddExpenses],
            self::Ca => [Ability::SeeAllExpenses, Ability::SeeInvoices, Ability::SeeBank, Ability::SeeProfit, Ability::AskQuestions, Ability::DownloadPack, Ability::CloseMonth],
        };
    }

    /** @return list<Ability> the owner may switch these on for one person */
    public function canBeAllowed(): array
    {
        return match ($this) {
            self::Accountant => [Ability::SeeProfit, Ability::SeeSalaries, Ability::DownloadPack],
            self::Ca => [Ability::SeeSalaries],
            self::Owner, self::Staff => [],
        };
    }
}
