<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Companies\Actions\CreateCompany;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\Expenses\Actions\SaveExpense;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Identity\Models\User;
use App\Support\Company\CompanyContext;

/** A made-up company with an owner. Most tests start with one. */
final readonly class Office
{
    public User $owner;

    public Company $company;

    public string $url;

    /** @param array<string, mixed> $details */
    public function __construct(string $name = 'Sample IT', array $details = ['state_code' => '29'])
    {
        $this->owner = User::factory()->create(['name' => 'Sunil', 'email' => fake()->unique()->safeEmail()]);
        $this->company = app(CreateCompany::class)->handle($this->owner, $name, $details);
        $this->url = "/c/{$this->company->id}";
    }

    public function in(callable $work): mixed
    {
        return app(CompanyContext::class)->run($this->company->id, $work(...));
    }

    /** @param list<string> $allowed */
    public function add(string $name, Role $role, array $allowed = [], int $limitPaise = 0): User
    {
        $user = User::factory()->create(['name' => $name, 'email' => fake()->unique()->safeEmail()]);
        $this->in(fn () => Membership::create(['company_id' => $this->company->id, 'user_id' => $user->id, 'role' => $role, 'allowed' => $allowed, 'approve_limit_paise' => $limitPaise]));

        return $user;
    }

    public function category(string $code): string
    {
        return $this->in(fn () => Category::query()->where('code', $code)->sole()->id);
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed> what the expense form sends
     */
    public function form(array $details = []): array
    {
        return ['payee' => 'City Computers', 'amount_paise' => 80_000, 'spent_on' => now('Asia/Kolkata')->toDateString(), 'category_id' => $this->category('computer_repair'), 'paid_from' => 'company', 'paid_how' => 'upi', ...$details];
    }

    /** @param array<string, mixed> $details */
    public function expense(array $details = [], ?User $by = null): Expense
    {
        return $this->in(function () use ($details, $by): Expense {
            $expense = new Expense;
            $expense->added_by = ($by ?? $this->owner)->id;

            return app(SaveExpense::class)->handle($expense, $this->form($details));
        });
    }
}
