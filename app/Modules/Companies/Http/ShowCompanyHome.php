<?php

declare(strict_types=1);

namespace App\Modules\Companies\Http;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Support\Company\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ShowCompanyHome
{
    public function __invoke(Request $request, CompanyContext $context): Response|RedirectResponse
    {
        $company = Company::query()->findOrFail($context->requireCompanyId());
        $membership = $request->attributes->get('membership');

        if ($company->setup_step !== null && $membership instanceof Membership && $membership->may(Ability::ManageCompany)) {
            return to_route('setup.sells', $company->id);
        }

        return Inertia::render('company-home', ['company' => $company->only('id', 'name')]);
    }
}
