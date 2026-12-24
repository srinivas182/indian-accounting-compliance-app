<?php

declare(strict_types=1);

namespace App\Modules\ToPay\Http;

use App\Modules\Bank\Matching\Matcher;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Events\ExpenseSettled;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Support\PaymentWarnings;
use App\Modules\History\History;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Bills that are not paid yet, the most urgent first. */
final readonly class ToPayController
{
    public function index(PaymentWarnings $warnings): Response
    {
        $today = now('Asia/Kolkata')->toDateString();
        $bills = Expense::query()->visible()->with('payee', 'category', 'bill')->where('paid_from', PaidFrom::NotPaid)->where('status', ExpenseStatus::Approved)->whereNull('cancelled_at')
            ->orderByRaw('coalesce(due_on, spent_on + 30)')->get();

        return Inertia::render('to-pay/index', [
            'today' => $today,
            'bills' => $bills->map(function (Expense $e) use ($today, $warnings): array {
                $due = $e->due_on ?? $e->spent_on?->copy()->addDays(30);

                return [
                    'id' => $e->id, 'payee' => $e->payee?->name, 'category' => $e->category?->name, 'billNumber' => $e->bill_number, 'amountPaise' => $e->amount_paise,
                    'due' => $due?->format('j M Y'), 'isGuess' => $e->due_on === null, 'lateDays' => $due === null ? 0 : max(0, (int) $due->diffInDays($today)), 'dueSoon' => $due !== null && $due->toDateString() <= now('Asia/Kolkata')->addDays(7)->toDateString(),
                    'warnings' => $warnings->for($e),
                ];
            })->all(),
        ]);
    }

    /** The money left the bank. The statement confirms it later. */
    public function paid(Request $request, string $company, string $id, History $history, Matcher $matcher): RedirectResponse
    {
        $data = $request->validate(['paid_how' => ['required', 'in:upi,card,cash,bank'], 'reference' => ['nullable', 'string', 'max:60']], ['paid_how.*' => 'Choose how you paid.']);
        $expense = Expense::query()->visible()->with('payee')->where('paid_from', PaidFrom::NotPaid)->whereNull('cancelled_at')->findOrFail($id);

        DB::transaction(function () use ($expense, $data, $history): void {
            $expense->update(['paid_from' => PaidFrom::Company, 'paid_how' => $data['paid_how'], 'reference' => $data['reference'] ?? $expense->reference]);
            $facts = $expense->bill?->billFacts();

            // The person saw the warning and paid. From now on this is the known account.
            if ($facts?->payToHash !== null) {
                $expense->payee?->update(['pay_to_hash' => $facts->payToHash, 'pay_to_last4' => $facts->payToLast4]);
            }

            $history->record('expense.paid', $expense, after: ['name' => $expense->payee?->name, 'amount_paise' => $expense->amount_paise]);
            ExpenseSettled::dispatch($expense);
        });

        return back()->with('done', 'Marked as paid. We check it with your statement.')->with('undo', route('to-pay.not-paid', [$company, $id]));
    }

    public function notPaid(string $company, string $id): RedirectResponse
    {
        $expense = Expense::query()->visible()->where('paid_from', PaidFrom::Company)->whereNull('cancelled_at')->findOrFail($id);
        $expense->update(['paid_from' => PaidFrom::NotPaid, 'paid_how' => null]);
        ExpenseSettled::dispatch($expense);

        return back()->with('done', 'Back in the list.');
    }
}
