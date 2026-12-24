<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Companies\Actions\CreateCompany;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Support\Company\CompanyContext;
use Illuminate\Database\Seeder;

/** Made-up people and a company for local work and browser tests. Never real customer data. */
final class DatabaseSeeder extends Seeder
{
    /** Sign in with these numbers. The code is SIGN_IN_TEST_CODE, or in the log. */
    public const PEOPLE = [
        ['Sunil', '+919800000010', Role::Owner],
        ['Priya', '+919800000011', Role::Accountant],
        ['Arjun', '+919800000012', Role::Staff],
        ['Lakshmi', '+919800000013', Role::Ca],
    ];

    public function run(CreateCompany $createCompany, CompanyContext $context): void
    {
        $users = array_map(fn (array $p): User => User::query()->create(['name' => $p[0], 'mobile' => $p[1]]), self::PEOPLE);
        $company = $createCompany->handle($users[0], 'Sample IT Services', ['state_code' => '29', 'address' => '12 Test Road, Bengaluru 560001']);

        $context->run($company->id, function () use ($users, $company): void {
            foreach (array_slice(self::PEOPLE, 1, null, true) as $place => $person) {
                Membership::create([
                    'company_id' => $company->id, 'user_id' => $users[$place]->id, 'role' => $person[2],
                    'approve_limit_paise' => $person[2] === Role::Accountant ? 500_000 : 0,
                ]);
            }
        });
    }
}
