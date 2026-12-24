<?php

declare(strict_types=1);

namespace App\Support\Company;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * For timed work. The website's login cannot list all companies, on purpose.
 * This asks one small database function that gives only their IDs.
 */
final class ForEachCompany
{
    /** @param Closure(string): mixed $work usually puts one job in the queue */
    public function run(Closure $work): void
    {
        foreach (DB::select('select id from company_ids_for_timed_work() as id') as $row) {
            $work((string) $row->id);
        }
    }
}
