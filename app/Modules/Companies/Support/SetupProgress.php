<?php

declare(strict_types=1);

namespace App\Modules\Companies\Support;

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\People\Models\Invite;
use App\Modules\Settings\Settings;
use App\Support\Money\Rupees;

/** What is done and what comes next for a new company. */
final readonly class SetupProgress
{
    public function __construct(private Settings $settings) {}

    /** @return list<array{title: string, note: string, done: bool, path: string|null}> */
    public function for(Company $company): array
    {
        $people = Membership::query()->where('company_id', $company->id)->whereNull('ended_at')->count() - 1;
        $waiting = Invite::query()->open()->count();

        return [
            ['title' => 'Company details', 'note' => $company->gstin === null ? 'No GST number' : 'Checked with your GST number', 'done' => true, 'path' => '/settings/company'],
            ['title' => 'Approval rule', 'note' => 'You approve anything above '.Rupees::format($this->settings->int('approval_limit_paise')), 'done' => true, 'path' => '/settings/approvals'],
            ['title' => 'People', 'note' => $people + $waiting === 0 ? 'Add your accountant and CA' : "{$people} joined, {$waiting} waiting", 'done' => $people + $waiting > 0, 'path' => '/people'],
        ];
    }
}
