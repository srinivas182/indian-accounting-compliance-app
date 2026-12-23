<?php

declare(strict_types=1);

namespace App\Modules\Companies\Http;

use App\Modules\Companies\Models\Company;
use App\Support\Company\CompanyContext;
use Inertia\Inertia;
use Inertia\Response;

final class ShowCompanyHome
{
    public function __invoke(CompanyContext $context): Response
    {
        $company = Company::query()->findOrFail($context->requireCompanyId());

        return Inertia::render('company-home', ['company' => $company->only('id', 'name')]);
    }
}
