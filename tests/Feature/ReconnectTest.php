<?php

declare(strict_types=1);

use App\Support\Company\CompanyContext;
use Illuminate\Support\Facades\DB;

$current = fn (): string => DB::selectOne("select current_setting('app.company_id', true) as id")->id;

it('gives the company to a connection that was dropped and opened again', function () use ($current): void {
    $company = (string) Str::uuid7();
    app(CompanyContext::class)->enter($company);
    DB::reconnect();

    expect($current())->toBe($company);
});

it('does not give an old company to a new connection', function () use ($current): void {
    app(CompanyContext::class)->enter((string) Str::uuid7());
    DB::disconnect();
    app(CompanyContext::class)->clear();

    expect($current())->toBe('');
});

it('starts without a database', function (): void {
    config(['database.connections.pgsql.port' => 1]);
    DB::purge();
    app(CompanyContext::class)->clear();

    $this->get('/')->assertOk();
    config(['database.connections.pgsql.port' => env('DB_PORT', 5432)]);
    DB::purge();
});
