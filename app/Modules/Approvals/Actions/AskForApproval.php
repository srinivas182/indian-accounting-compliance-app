<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Actions;

use App\Modules\Approvals\Approvers;
use App\Modules\Approvals\Models\ApprovalLink;
use App\Modules\Companies\Models\Membership;
use App\Modules\Expenses\Models\Expense;
use App\Support\Company\CompanyContext;
use App\Support\Messages\Message;
use App\Support\Messages\Messenger;
use App\Support\Money\Rupees;
use Illuminate\Support\Str;

final readonly class AskForApproval
{
    public function __construct(private Approvers $approvers, private Messenger $messenger, private CompanyContext $context) {}

    public function handle(Expense $expense): void
    {
        foreach ($this->approvers->owners() as $owner) {
            $this->ask($expense, $owner);
        }
    }

    /** Again to the owner after a day, and to the backup if there is one. */
    public function remind(Expense $expense): void
    {
        foreach ($this->approvers->owners()->concat($this->approvers->backups($expense)) as $person) {
            $this->ask($expense, $person, isReminder: true);
        }

        $expense->update(['reminded_at' => now()]);
    }

    private function ask(Expense $expense, Membership $to, bool $isReminder = false): void
    {
        $expense->loadMissing('payee', 'category', 'adder');
        $token = Str::random(48);
        ApprovalLink::create([
            'expense_id' => $expense->id,
            'user_id' => $to->user_id,
            'token_hash' => hash('sha256', $token),
            'amount_paise' => (int) $expense->amount_paise,
            'expires_at' => now()->addDays(ApprovalLink::DAYS),
        ]);

        $amount = Rupees::format((int) $expense->amount_paise);
        $this->messenger->toPerson($to->user, new Message(
            template: 'approval',
            title: ($isReminder ? 'Still waiting: ' : '')."{$expense->adder->name} asks for {$amount}",
            lines: array_values(array_filter([
                "Paid to {$expense->payee?->name}, for ".lcfirst((string) $expense->category?->name).'.',
                $expense->purpose === null ? null : "Note: {$expense->purpose}",
                'Open it to approve, reject or ask. Nothing is approved until you press the button on the page.',
            ])),
            button: 'See and decide',
            url: route('approval.link', ['companyId' => $this->context->requireCompanyId(), 'token' => $token]),
            payloads: array_map(fn (string $do): string => "{$this->context->requireCompanyId()}|{$do}:{$expense->id}:{$expense->amount_paise}", ['yes', 'reject', 'question']),
        ), everyWay: true);
    }

    /** @return array{0: ApprovalLink, 1: Expense}|null when the link still works */
    public function open(string $token): ?array
    {
        $link = ApprovalLink::query()->with('user')->where('token_hash', hash('sha256', $token))->first();
        $expense = $link === null ? null : Expense::query()->with('payee', 'category', 'adder', 'bill', 'voucher')->find($link->expense_id);

        if ($link === null || $expense === null || $link->used_at !== null || $link->expires_at->isPast() || $link->amount_paise !== $expense->amount_paise) {
            return null;
        }

        $person = Membership::query()->where('company_id', $this->context->requireCompanyId())->where('user_id', $link->user_id)->whereNull('ended_at')->first();

        return $person !== null && $this->approvers->may($person, $expense) ? [$link, $expense] : null;
    }
}
