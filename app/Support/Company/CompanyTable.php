<?php

declare(strict_types=1);

namespace App\Support\Company;

use Illuminate\Support\Facades\DB;

/**
 * Call from a migration for every table that has a company_id.
 * A test fails if a table with company_id was not protected.
 */
final class CompanyTable
{
    public const CURRENT_COMPANY = "nullif(current_setting('app.company_id', true), '')::uuid";

    public const CURRENT_USER = "nullif(current_setting('app.user_id', true), '')::uuid";

    public static function protect(string $table): void
    {
        self::enable($table);

        $rule = 'company_id = '.self::CURRENT_COMPANY;
        DB::statement("create policy company_only on {$table} using ({$rule}) with check ({$rule})");
    }

    /** Turn the rules on, also for the owner of the table. */
    public static function enable(string $table): void
    {
        DB::statement("alter table {$table} enable row level security");
        DB::statement("alter table {$table} force row level security");
    }
}
