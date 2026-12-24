<?php

declare(strict_types=1);

namespace App\Modules\Approvals;

use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Settings\Settings;
use App\Support\Company\CompanyContext;
use Illuminate\Database\Eloquent\Collection;

/** Who must agree, and who may. All approval rules are here. */
final readonly class Approvers
{
    public const BACKUP_AFTER_HOURS = 24;

    public function __construct(private Settings $settings, private CompanyContext $context) {}

    /** An owner's own expense needs nobody. Others need approval above the limit. */
    public function needsApproval(string $addedBy, int $amountPaise): bool
    {
        $role = Membership::query()->where('company_id', $this->context->requireCompanyId())->where('user_id', $addedBy)->whereNull('ended_at')->first()?->role;

        return $role !== Role::Owner && $amountPaise > $this->settings->int('approval_limit_paise');
    }

    public function may(Membership $person, Expense $expense): bool
    {
        if ($expense->status !== ExpenseStatus::Waiting || $expense->cancelled_at !== null || $person->ended_at !== null) {
            return false;
        }

        if ($person->role === Role::Owner) {
            return true;
        }

        // The backup: another person, within the limit, and only after the owner had a day to answer.
        return $person->role === Role::Accountant
            && $person->user_id !== $expense->added_by
            && $person->approve_limit_paise >= (int) $expense->amount_paise
            && $this->settings->on('backup_approver')
            && $expense->asked_at !== null && $expense->asked_at->lte(now()->subHours(self::BACKUP_AFTER_HOURS));
    }

    /** @return Collection<int, Membership> */
    public function owners(): Collection
    {
        return $this->people(Role::Owner);
    }

    /** @return Collection<int, Membership> */
    public function backups(Expense $expense): Collection
    {
        return $this->people(Role::Accountant)->filter(fn (Membership $m): bool => $this->may($m, $expense));
    }

    /** @return Collection<int, Membership> */
    private function people(Role $role): Collection
    {
        return Membership::query()->with('user')->where('company_id', $this->context->requireCompanyId())->where('role', $role)->whereNull('ended_at')->get();
    }
}
