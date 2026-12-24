<?php

declare(strict_types=1);

namespace App\Modules\Questions;

use App\Modules\Bank\Models\BankLine;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Models\Membership;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Invoices\Models\Invoice;
use App\Support\Money\Money;
use App\Support\Money\Rupees;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** The entries a question can be about: how to find them, name them, open them, and who may see them. */
final readonly class Subjects
{
    public const TYPES = ['Expense', 'Invoice', 'BankLine'];

    public function __construct(private CurrentMember $member) {}

    /** Only when the person who asks may see it. */
    public function find(string $type, string $id): ?Model
    {
        return match ($type) {
            'Expense' => Expense::query()->visible()->with('payee', 'category')->find($id),
            'Invoice' => $this->member->may(Ability::SeeInvoices) ? Invoice::query()->with('customer')->find($id) : null,
            'BankLine' => $this->line($id),
            default => null,
        };
    }

    private function line(string $id): ?BankLine
    {
        $line = $this->member->may(Ability::SeeBank) ? BankLine::query()->with('category')->find($id) : null;

        return $line !== null && $line->category?->is_private && ! $this->member->may(Ability::SeeSalaries) ? null : $line;
    }

    public function name(Model $subject): string
    {
        return Str::limit(match (true) {
            $subject instanceof Expense => Rupees::format((int) $subject->amount_paise)." to {$subject->payee?->name}",
            $subject instanceof Invoice => "Invoice {$subject->number}, {$subject->customer->name}, ".Money::format($subject->total, $subject->currency),
            $subject instanceof BankLine => Rupees::format($subject->size()).($subject->isIn() ? ' in, ' : ' out, ').($subject->party === null ? $subject->words : Str::title($subject->party)),
            default => 'An entry',
        }, 190);
    }

    public function day(Model $subject): ?Carbon
    {
        return match (true) {
            $subject instanceof Expense => $subject->spent_on, $subject instanceof Invoice, $subject instanceof BankLine => $subject->dated, default => null,
        };
    }

    public static function path(?string $type, ?string $id): ?string
    {
        return match ($type) {
            'Expense' => "/expenses/{$id}", 'Invoice' => "/invoices/{$id}", 'BankLine' => "/bank/lines/{$id}", default => null,
        };
    }

    /** May this other person open it? A question must not go to someone who cannot see the entry. */
    public function opensFor(Model $subject, Membership $person): bool
    {
        $isPrivate = ($subject instanceof Expense || $subject instanceof BankLine) && $subject->category?->is_private === true;

        if ($isPrivate && ! $person->may(Ability::SeeSalaries)) {
            return false;
        }

        return match (true) {
            $subject instanceof Expense => $person->may(Ability::SeeAllExpenses) || $subject->added_by === $person->user_id,
            $subject instanceof Invoice => $person->may(Ability::SeeInvoices),
            $subject instanceof BankLine => $person->may(Ability::SeeBank),
            default => false,
        };
    }
}
