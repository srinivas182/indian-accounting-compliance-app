<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Approvals\Actions\AskForApproval;
use App\Modules\Approvals\Approvers;
use App\Modules\Approvals\Models\ApprovalLink;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Events\ExpenseSettled;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\Payee;
use App\Modules\History\History;
use App\Support\Company\CompanyContext;
use Illuminate\Support\Facades\DB;

/** The one place where an expense becomes real. The website, WhatsApp and email all come through here. */
final readonly class SaveExpense
{
    private const TRACKED = ['amount_paise', 'gst_paise', 'spent_on', 'payee_id', 'category_id', 'paid_from', 'paid_how', 'purpose', 'bill_number', 'no_bill_reason'];

    /** A change in one of these needs a new approval. */
    private const DECIDED_ON = ['amount_paise', 'payee_id', 'paid_from'];

    public function __construct(private CompanyContext $context, private History $history, private Approvers $approvers, private AskForApproval $ask) {}

    /** @param array<string, mixed> $details with "payee" as a name */
    public function handle(Expense $expense, array $details): Expense
    {
        return DB::transaction(function () use ($expense, $details): Expense {
            $isNew = ! $expense->exists || $expense->status === ExpenseStatus::Draft;
            $before = $isNew ? null : $this->describe($expense);
            $payee = Payee::named((string) $details['payee']);
            unset($details['payee']);

            $expense->fill([...$details, 'payee_id' => $payee->id]);
            $expense->added_by ??= (string) $this->context->userId();
            $mustAsk = $this->decideStatus($expense, $isNew);
            $expense->save();

            // Next time the same shop needs one tap less.
            $payee->update(['category_id' => $expense->category_id]);
            $this->rememberAccount($expense, $payee, $isNew);
            $expense->load('payee', 'category', 'adder');
            $after = $this->describe($expense);

            if ($before !== $after) {
                $this->history->record($isNew ? 'expense.added' : 'expense.changed', $expense, $before, $after);
            }

            if ($mustAsk) {
                ApprovalLink::query()->where('expense_id', $expense->id)->whereNull('used_at')->update(['used_at' => now()]);
                $this->ask->handle($expense);
            }

            ExpenseSettled::dispatch($expense);

            return $expense;
        });
    }

    /** The first account is remembered. A new one replaces it only when a person saved the bill after seeing the warning. */
    private function rememberAccount(Expense $expense, Payee $payee, bool $isNew): void
    {
        $facts = $isNew ? $expense->bill?->billFacts() : null;

        if ($facts?->payToHash !== null && $payee->pay_to_hash === null) {
            $payee->update(['pay_to_hash' => $facts->payToHash, 'pay_to_last4' => $facts->payToLast4]);
        }
    }

    /** Returns true when approval must be asked for (again). */
    private function decideStatus(Expense $expense, bool $isNew): bool
    {
        if (! $isNew) {
            $editor = Membership::query()->where('company_id', $this->context->requireCompanyId())->where('user_id', $this->context->userId())->whereNull('ended_at')->first();
            $matters = $expense->isDirty(self::DECIDED_ON) || $expense->status === ExpenseStatus::Rejected;

            // An owner who changes an entry has seen it.
            if ($editor?->role === Role::Owner || ! $matters) {
                return false;
            }
        }

        $needs = $this->approvers->needsApproval($expense->added_by, (int) $expense->amount_paise);
        $expense->fill([
            'status' => $needs ? ExpenseStatus::Waiting : ExpenseStatus::Approved,
            'asked_at' => $needs ? now() : null,
            'reminded_at' => null,
            'decided_by' => null,
            'decided_at' => null,
            'decision_note' => null,
        ]);

        return $needs;
    }

    /** @return array<string, mixed> */
    private function describe(Expense $expense): array
    {
        $expense->loadMissing('payee', 'category');

        return [
            ...array_map(fn (mixed $v): mixed => $v instanceof \BackedEnum ? $v->value : ($v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v), $expense->only(self::TRACKED)),
            'name' => $expense->payee?->name,
            'category' => $expense->category?->name,
        ];
    }
}
