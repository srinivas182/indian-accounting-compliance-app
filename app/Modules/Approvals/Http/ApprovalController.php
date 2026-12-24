<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Http;

use App\Modules\Approvals\Actions\AskForApproval;
use App\Modules\Approvals\Actions\Decide;
use App\Modules\Approvals\Approvers;
use App\Modules\Approvals\Models\Comment;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Support\ExpenseView;
use App\Support\Money\Rupees;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final readonly class ApprovalController
{
    public function __construct(private CurrentMember $member, private Decide $decide) {}

    /** Only what this person can decide now. */
    public function index(Approvers $approvers, ExpenseView $view): Response
    {
        $waiting = Expense::query()->visible()->where('status', ExpenseStatus::Waiting)->whereNull('cancelled_at')->with('payee', 'category', 'adder', 'bill', 'voucher')->oldest('asked_at')->get()
            ->filter(fn (Expense $e): bool => $approvers->may($this->member->get(), $e));

        return Inertia::render('approvals/index', [
            'waiting' => array_values($waiting->map(fn (Expense $e): array => [...$view->full($e), 'comments' => Comment::about($e)])->all()),
        ]);
    }

    public function decide(Request $request, string $company, string $id): RedirectResponse
    {
        $data = $request->validate([
            'answer' => ['required', 'in:yes,no,ask'],
            'note' => ['required_unless:answer,yes', 'nullable', 'string', 'max:300'],
        ], ['note.required_unless' => 'Write a few words, so the person knows why.']);

        try {
            $expense = $data['answer'] === 'ask'
                ? $this->decide->ask($id, $this->member->get(), (string) $data['note'])
                : $this->decide->handle($id, $this->member->get(), $data['answer'] === 'yes', $data['note'] ?? null);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['note' => $e->getMessage()]);
        }

        $amount = Rupees::format((int) $expense->amount_paise);

        return back()->with('done', match ($data['answer']) {
            'yes' => "Approved {$amount}. {$expense->adder->name} is told.",
            'no' => "Not approved. {$expense->adder->name} is told why.",
            default => "Your question is sent to {$expense->adder->name}.",
        });
    }

    /** An answer or a note on an expense. */
    public function comment(Request $request, string $company, string $id, AskForApproval $ask): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']], ['body.required' => 'Write something first.']);
        $expense = Expense::query()->visible()->findOrFail($id);
        Comment::create(['subject_type' => 'Expense', 'subject_id' => $expense->id, 'user_id' => $this->member->userId(), 'body' => $data['body']]);

        // The owner asked and now has the answer: a new link to decide.
        if ($expense->status === ExpenseStatus::Waiting && $expense->added_by === $this->member->userId()) {
            $ask->handle($expense);
        }

        return back()->with('done', 'Sent.');
    }
}
