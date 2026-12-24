<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Actions;

use App\Modules\Approvals\Approvers;
use App\Modules\Approvals\Models\ApprovalLink;
use App\Modules\Approvals\Models\Comment;
use App\Modules\Companies\Models\Membership;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Events\ExpenseSettled;
use App\Modules\Expenses\Models\Expense;
use App\Modules\History\History;
use App\Support\Company\CompanyContext;
use App\Support\Messages\Message;
use App\Support\Messages\Messenger;
use App\Support\Money\Rupees;
use DomainException;
use Illuminate\Support\Facades\DB;

final readonly class Decide
{
    public function __construct(private Approvers $approvers, private History $history, private Messenger $messenger, private CompanyContext $context) {}

    /** @throws DomainException when it was decided already, or this person may not decide */
    public function handle(string $expenseId, Membership $by, bool $yes, ?string $note = null): Expense
    {
        return DB::transaction(function () use ($expenseId, $by, $yes, $note): Expense {
            $expense = $this->locked($expenseId, $by);
            $expense->update([
                'status' => $yes ? ExpenseStatus::Approved : ExpenseStatus::Rejected,
                'decided_by' => $by->user_id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);
            ApprovalLink::query()->where('expense_id', $expense->id)->whereNull('used_at')->update(['used_at' => now()]);
            $expense->load('payee', 'category', 'adder');
            $this->history->record($yes ? 'expense.approved' : 'expense.rejected', $expense, after: ['name' => $expense->payee?->name, 'amount_paise' => $expense->amount_paise, 'note' => $note], byUserId: $by->user_id);

            if ($yes) {
                ExpenseSettled::dispatch($expense);
            }

            $amount = Rupees::format((int) $expense->amount_paise);
            $this->tellAdder($expense, new Message(
                template: 'update',
                title: $yes ? "Approved: {$amount} to {$expense->payee?->name}" : "Not approved: {$amount} to {$expense->payee?->name}",
                lines: [$by->user->name.($yes ? ' approved it.' : ' did not approve it.'), ...($note === null ? [] : ["Reason: {$note}"])],
                button: 'Open it',
                url: route('expenses.show', [$this->context->requireCompanyId(), $expense->id]),
            ));

            return $expense;
        });
    }

    /** The expense keeps waiting. The person who sent it gets the question. */
    public function ask(string $expenseId, Membership $by, string $question): Expense
    {
        return DB::transaction(function () use ($expenseId, $by, $question): Expense {
            $expense = $this->locked($expenseId, $by)->load('payee', 'adder');
            Comment::create(['subject_type' => 'Expense', 'subject_id' => $expense->id, 'user_id' => $by->user_id, 'body' => $question]);
            $this->tellAdder($expense, new Message(
                template: 'question',
                title: "{$by->user->name} has a question",
                lines: ['About '.Rupees::format((int) $expense->amount_paise)." to {$expense->payee?->name}:", $question],
                button: 'Answer',
                url: route('expenses.show', [$this->context->requireCompanyId(), $expense->id]),
                payloads: ["{$this->context->requireCompanyId()}|answer:{$expense->id}"],
            ));

            return $expense;
        });
    }

    private function locked(string $expenseId, Membership $by): Expense
    {
        $by->loadMissing('user');
        $expense = Expense::query()->lockForUpdate()->findOrFail($expenseId);

        if (! $this->approvers->may($by, $expense)) {
            throw new DomainException('This was decided already, or it is not yours to decide.');
        }

        return $expense;
    }

    private function tellAdder(Expense $expense, Message $message): void
    {
        $this->messenger->toPerson($expense->adder, $message);
    }
}
