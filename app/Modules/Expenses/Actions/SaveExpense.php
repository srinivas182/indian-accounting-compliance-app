<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\Payee;
use App\Modules\History\History;
use App\Support\Company\CompanyContext;
use Illuminate\Support\Facades\DB;

/** The one place where an expense becomes real. The website, WhatsApp and email all come through here. */
final readonly class SaveExpense
{
    private const TRACKED = ['amount_paise', 'gst_paise', 'spent_on', 'payee_id', 'category_id', 'paid_from', 'paid_how', 'purpose', 'bill_number'];

    public function __construct(private CompanyContext $context, private History $history) {}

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

            if ($isNew) {
                $expense->status = ExpenseStatus::Approved;
            }

            $expense->save();

            // Next time the same shop needs one tap less.
            $payee->update(['category_id' => $expense->category_id, 'gstin' => $details['gstin'] ?? $payee->gstin]);
            $expense->load('payee', 'category');
            $after = $this->describe($expense);

            if ($before !== $after) {
                $this->history->record($isNew ? 'expense.added' : 'expense.changed', $expense, $before, $after);
            }

            return $expense;
        });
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
