<?php

declare(strict_types=1);

namespace App\Modules\Companies\Actions;

use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\History\History;
use App\Modules\Identity\Models\User;
use App\Support\Company\CompanyContext;
use Illuminate\Support\Facades\DB;

final readonly class CreateCompany
{
    public function __construct(private CompanyContext $context, private History $history) {}

    /** Creates the company with its first owner. A company never exists without one. */
    public function handle(User $owner, string $name): Company
    {
        $company = new Company(['name' => $name]);
        $company->id = $company->newUniqueId();

        return $this->context->run($company->id, fn (): Company => DB::transaction(function () use ($company, $owner, $name): Company {
            $company->save();

            Membership::create([
                'company_id' => $company->id,
                'user_id' => $owner->id,
                'role' => Role::Owner,
            ]);

            $this->history->record('company.created', $company, after: ['name' => $name], byUserId: $owner->id);

            return $company;
        }));
    }
}
