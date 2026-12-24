<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Row rules also apply to the table owner, so the list is kept in a small table of its own: IDs only.
        DB::unprepared(<<<'SQL'
            create table company_list (id uuid primary key);
            revoke all on company_list from public, accounts_app;

            create or replace function remember_company() returns trigger language plpgsql security definer set search_path = public as $$
            begin
                insert into company_list (id) values (new.id) on conflict do nothing;
                return new;
            end $$;
            create trigger companies_remember after insert on companies for each row execute function remember_company();

            create or replace function company_ids_for_timed_work() returns setof uuid language sql security definer set search_path = public stable as
            $$ select id from company_list order by id $$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('drop trigger if exists companies_remember on companies; drop function if exists remember_company(); drop function if exists company_ids_for_timed_work(); drop table if exists company_list;');
    }
};
