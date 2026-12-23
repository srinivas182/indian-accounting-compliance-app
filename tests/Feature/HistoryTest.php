<?php

declare(strict_types=1);

use App\Modules\Companies\Actions\CreateCompany;
use App\Modules\History\Models\HistoryEntry;
use App\Modules\Identity\Models\User;
use App\Support\Company\CompanyContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->sunil = User::factory()->create();
    $this->company = app(CreateCompany::class)->handle($this->sunil, 'First Company');
    app(CompanyContext::class)->enter($this->company->id);
});

it('records who created the company', function (): void {
    $entry = HistoryEntry::query()->sole();

    expect($entry->action)->toBe('company.created')
        ->and($entry->user_id)->toBe($this->sunil->id)
        ->and($entry->after)->toBe(['name' => 'First Company']);
});

it('cannot be changed', fn () => DB::table('history')->update(['action' => 'changed']))
    ->throws(QueryException::class, 'cannot be changed or deleted');

it('cannot be deleted', fn () => DB::table('history')->delete())
    ->throws(QueryException::class, 'cannot be changed or deleted');
