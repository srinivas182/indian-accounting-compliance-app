<?php

declare(strict_types=1);

namespace App\Modules\DailyNote;

use App\Modules\Approvals\Approvers;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Questions\Models\Question;
use App\Modules\TaxDates\TaxDates;
use Illuminate\Database\Eloquent\Builder;

/** What waits for one person today. The same list makes the daily message and the CA's overview of clients. */
final readonly class WorkList
{
    /** After this many days the owner hears about it too. */
    private const LATE_DAYS = 7;

    public function __construct(private Approvers $approvers, private TaxDates $taxDates) {}

    /** @return list<array{text: string, count: int, path: string}> */
    public function for(Membership $person): array
    {
        $isOwner = $person->role === Role::Owner;
        $today = now('Asia/Kolkata');
        $say = fn (int $count, string $one, string $many, string $path): ?array => $count === 0 ? null : ['text' => $count === 1 ? $one : "{$count} {$many}", 'count' => $count, 'path' => $path];
        $drafts = Expense::query()->where('status', ExpenseStatus::Draft)->whereNull('cancelled_at')->when(! $person->may(Ability::PayPeople) || $isOwner, fn (Builder $q) => $q->where('added_by', $person->user_id));
        // The accountant works on these each day. The owner is told only when they stay too long, or the month ends.
        $lines = BankLine::query()->open()->when($isOwner && $today->daysInMonth - $today->day > 3, fn (Builder $q) => $q->where('created_at', '<', now()->subDays(self::LATE_DAYS)));

        return array_values(array_filter([
            $say($this->toApprove($person), 'One expense waits for your approval', 'expenses wait for your approval', '/approvals'),
            $say(Question::query()->waitingFor($person->user_id)->count(), 'One question waits for you', 'questions wait for you', '/questions'),
            $isOwner ? $say(Question::query()->where('state', 'open')->where('assigned_to', '!=', $person->user_id)->whereDate('due_on', '<', $today->copy()->subDays(self::LATE_DAYS)->toDateString())->count(), 'One question to your team is late', 'questions to your team are late', '/questions') : null,
            $person->may(Ability::AddExpenses) ? $say($drafts->count(), 'One bill is not finished', 'bills are not finished', '/bills') : null,
            $person->may(Ability::MatchBank) ? $say($lines->count(), 'One bank line needs a bill or an answer', 'bank lines need a bill or an answer', '/bank') : null,
            $person->may(Ability::PayPeople) ? $say($this->billsDue(), 'One bill is due', 'bills are due', '/to-pay') : null,
            ...($person->may(Ability::SeeInvoices) ? $this->taxes() : []),
        ]));
    }

    private function toApprove(Membership $person): int
    {
        return $person->may(Ability::PayPeople) ? Expense::query()->where('status', ExpenseStatus::Waiting)->whereNull('cancelled_at')->get()->filter(fn (Expense $e): bool => $this->approvers->may($person, $e))->count() : 0;
    }

    private function billsDue(): int
    {
        return Expense::query()->where('paid_from', PaidFrom::NotPaid)->where('status', ExpenseStatus::Approved)->whereNull('cancelled_at')->whereDate('due_on', '<=', now('Asia/Kolkata')->addDays(2)->toDateString())->count();
    }

    /** @return list<array{text: string, count: int, path: string}> */
    private function taxes(): array
    {
        return array_values(array_map(fn (array $d): array => ['text' => $d['title'].' '.match (true) {
            $d['days'] < 0 => 'is late', $d['days'] === 0 => 'is due today', $d['days'] === 1 => 'is due tomorrow', default => "is due in {$d['days']} days",
        }, 'count' => 1, 'path' => '/close/tax-dates'], array_filter($this->taxDates->around(30, 3), fn (array $d): bool => ! $d['done'])));
    }
}
