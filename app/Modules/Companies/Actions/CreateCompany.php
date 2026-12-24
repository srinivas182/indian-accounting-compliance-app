<?php

declare(strict_types=1);

namespace App\Modules\Companies\Actions;

use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\Expenses\Actions\AddStartingCategories;
use App\Modules\History\History;
use App\Modules\Identity\Models\User;
use App\Support\Company\CompanyContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class CreateCompany
{
    public function __construct(private CompanyContext $context, private History $history, private AddStartingCategories $categories) {}

    /**
     * Creates the company with its first owner. A company never exists without one.
     *
     * @param  array<string, mixed>  $details
     */
    public function handle(User $owner, string $name, array $details = []): Company
    {
        $company = new Company(['name' => $name, 'mail_code' => Str::lower(Str::random(10)), ...$details]);
        $company->id = $company->newUniqueId();

        return $this->context->run($company->id, fn (): Company => DB::transaction(function () use ($company, $owner, $name, $details): Company {
            $company->save();

            Membership::create([
                'company_id' => $company->id,
                'user_id' => $owner->id,
                'role' => Role::Owner,
            ]);

            $this->categories->handle();
            $this->history->record('company.created', $company, after: array_filter(['name' => $name, 'gstin' => $details['gstin'] ?? null]), byUserId: $owner->id);

            return $company;
        }));
    }
}
