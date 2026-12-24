<?php

declare(strict_types=1);

namespace App\Modules\Bot;

use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Models\Expense;
use App\Modules\StaffMoney\Balance;

/** The buttons. A title has at most 20 letters, because WhatsApp allows no more. */
final class Choices
{
    /**
     * The amount is part of the button. When it changes later, the old button does nothing.
     *
     * @return list<array{id: string, title: string}>
     */
    public static function approve(Expense $expense): array
    {
        return [
            ['id' => "yes:{$expense->id}:{$expense->amount_paise}", 'title' => 'Approve'],
            ['id' => "reject:{$expense->id}:{$expense->amount_paise}", 'title' => 'Do not approve'],
            ['id' => "question:{$expense->id}:{$expense->amount_paise}", 'title' => 'Ask a question'],
        ];
    }

    /** @return list<array{id: string, title: string}> */
    public static function paidFrom(Expense $expense): array
    {
        $third = Balance::of($expense->added_by)->advanceLeftPaise > 0 ? PaidFrom::Advance : PaidFrom::NotPaid;

        return array_map(fn (PaidFrom $p): array => ['id' => "from:{$expense->id}:{$p->value}", 'title' => $p === PaidFrom::Advance ? 'Cash given to me' : $p->label()], [PaidFrom::Own, PaidFrom::Company, $third]);
    }
}
