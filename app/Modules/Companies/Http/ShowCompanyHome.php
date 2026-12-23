<?php

declare(strict_types=1);

namespace App\Modules\Companies\Http;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Support\CurrentMember;
use App\Support\Company\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class ShowCompanyHome
{
    public function __invoke(CompanyContext $context, CurrentMember $member): Response|RedirectResponse
    {
        $company = Company::query()->findOrFail($context->requireCompanyId());

        if ($company->setup_step !== null && $member->may(Ability::ManageCompany)) {
            return to_route($company->setup_step === 3 ? 'setup.people' : 'setup.sells', $company->id);
        }

        return Inertia::render('company-home', ['company' => $company->only('id', 'name')]);
    }
}
