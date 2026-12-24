<?php

declare(strict_types=1);

use App\Modules\Companies\Actions\CreateCompany;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\History\Models\HistoryEntry;
use App\Modules\Identity\Models\User;
use App\Support\Company\CompanyContext;
use App\Support\Company\MissingCompany;
use App\Support\Company\WrongCompany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->sunil = User::factory()->create(['name' => 'Sunil']);
    $this->meena = User::factory()->create(['name' => 'Meena']);
    $this->first = app(CreateCompany::class)->handle($this->sunil, 'First Company');
    $this->second = app(CreateCompany::class)->handle($this->meena, 'Second Company');
});

it('uses a database login that cannot switch the rules off', function (): void {
    $login = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');

    expect($login->rolsuper)->toBeFalse()->and($login->rolbypassrls)->toBeFalse();
});

it('protects every table with company data that the website can open', function (): void {
    $unprotected = DB::select(<<<'SQL'
        select c.relname from pg_class c
        join pg_attribute a on a.attrelid = c.oid and a.attname = 'company_id' and not a.attisdropped
        where c.relnamespace = 'public'::regnamespace and c.relkind in ('r', 'p')
          and has_table_privilege(current_user, c.oid, 'select, insert, update, delete')
          and not (c.relrowsecurity and c.relforcerowsecurity
                   and exists (select 1 from pg_policy p where p.polrelid = c.oid))
    SQL);

    expect(array_column($unprotected, 'relname'))->toBe([]);
});

it('stops in Laravel when no company was chosen', function (): void {
    HistoryEntry::query()->count();
})->throws(MissingCompany::class);

it('returns nothing from PostgreSQL when no company was chosen', function (): void {
    expect(DB::table('history')->count())->toBe(0)
        ->and(DB::table('companies')->count())->toBe(0)
        ->and(DB::table('memberships')->count())->toBe(0);
});

it('shows only the current company, even to a query that forgets the company', function (): void {
    $names = fn (Company $company): array => app(CompanyContext::class)
        ->run($company->id, fn (): array => DB::table('history')->distinct()->pluck('company_id')->all());

    expect($names($this->first))->toBe([$this->first->id])
        ->and($names($this->second))->toBe([$this->second->id]);
});

it('refuses to write into another company, in Laravel', function (): void {
    app(CompanyContext::class)->run($this->first->id, function (): void {
        $entry = new HistoryEntry(['action' => 'x', 'subject_type' => 'x', 'subject_id' => $this->first->id]);
        $entry->company_id = $this->second->id;
        $entry->save();
    });
})->throws(WrongCompany::class);

it('refuses to write into another company, in PostgreSQL', function (): void {
    app(CompanyContext::class)->run($this->first->id, fn () => DB::table('memberships')->insert([
        'id' => (string) Str::uuid7(), 'company_id' => $this->second->id, 'user_id' => $this->sunil->id, 'role' => 'owner',
    ]));
})->throws(QueryException::class, 'row-level security');

it('cannot change or delete another company', function (): void {
    app(CompanyContext::class)->run($this->first->id, function (): void {
        expect(DB::table('companies')->where('id', $this->second->id)->update(['name' => 'Taken']))->toBe(0)
            ->and(DB::table('memberships')->where('company_id', $this->second->id)->delete())->toBe(0);
    });
});

it('lets a person list only their own companies before choosing one', function (): void {
    app(CompanyContext::class)->actAs($this->sunil->id);

    expect(Company::query()->pluck('name')->all())->toBe(['First Company'])
        ->and(Membership::query()->count())->toBe(1);
});

it('does not let a person raise their own role', function (): void {
    app(CompanyContext::class)->run($this->first->id, fn () => Membership::create([
        'company_id' => $this->first->id, 'user_id' => $this->meena->id, 'role' => Role::Staff,
    ]));
    app(CompanyContext::class)->actAs($this->meena->id);

    expect(DB::table('memberships')->where('user_id', $this->meena->id)->update(['role' => 'owner']))->toBe(0);
});

it('goes back to no company after the work, also when it fails', function (): void {
    try {
        app(CompanyContext::class)->run($this->first->id, fn () => throw new RuntimeException('stop'));
    } catch (RuntimeException) {
    }

    expect(app(CompanyContext::class)->companyId())->toBeNull()
        ->and(DB::table('history')->count())->toBe(0);
});
