<?php

declare(strict_types=1);

namespace App\Modules\Companies\Http;

use App\Modules\Companies\Models\Company;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Goes straight to the only company. Asks only when there are several. */
final class ChooseCompany
{
    public function __invoke(): Response|RedirectResponse
    {
        $companies = Company::query()->orderBy('name')->get(['id', 'name']);

        return $companies->count() === 1
            ? to_route('company.home', $companies->sole()->id)
            : Inertia::render('choose-company', ['companies' => $companies]);
    }
}
