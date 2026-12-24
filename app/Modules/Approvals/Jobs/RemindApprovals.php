<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Jobs;

use App\Modules\Approvals\Actions\AskForApproval;
use App\Modules\Approvals\Approvers;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Models\Expense;
use App\Support\Company\CompanyContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** For one company: one reminder a day after approval was asked for. */
final class RemindApprovals implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $companyId) {}

    public function handle(CompanyContext $context, AskForApproval $ask): void
    {
        $context->run($this->companyId, fn () => Expense::query()
            ->where('status', ExpenseStatus::Waiting)->whereNull('cancelled_at')->whereNull('reminded_at')
            ->where('asked_at', '<=', now()->subHours(Approvers::BACKUP_AFTER_HOURS))
            ->with('payee', 'category', 'adder')->get()->each($ask->remind(...)));
    }
}
