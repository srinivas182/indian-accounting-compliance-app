<?php

declare(strict_types=1);

use App\Support\Company\CompanyTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cash given to a person before they spend. A minus amount is money they gave back.
        Schema::create('advances', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('user_id')->constrained();
            $table->bigInteger('amount_paise');
            $table->date('dated');
            $table->string('paid_how', 20);
            $table->string('reference', 60)->nullable();
            $table->foreignUuid('recorded_by')->constrained('users');
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->index(['company_id', 'user_id']);
        });
        CompanyTable::protect('advances');

        Schema::create('paybacks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('user_id')->constrained();
            $table->string('number', 30);
            $table->date('dated');
            $table->bigInteger('total_paise'); // The expenses this settles
            $table->bigInteger('from_advance_paise')->default(0); // Settled from cash the person already held. Minus: they had spent more than they held.
            $table->bigInteger('paid_paise');
            $table->string('paid_how', 20)->nullable();
            $table->string('reference', 60)->nullable();
            $table->foreignUuid('recorded_by')->constrained('users');
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'user_id']);
        });
        DB::statement('alter table paybacks add constraint paybacks_adds_up check (total_paise = from_advance_paise + paid_paise and paid_paise >= 0 and total_paise >= 0)');
        CompanyTable::protect('paybacks');

        Schema::create('payback_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('payback_id')->constrained();
            $table->foreignUuid('expense_id')->constrained();
            $table->bigInteger('amount_paise');
            $table->timestampsTz();
            $table->unique(['payback_id', 'expense_id']);
            $table->index('expense_id');
        });
        CompanyTable::protect('payback_items');

        // The company's own address for forwarded bills. Hard to guess, so strangers cannot fill the inbox.
        Schema::table('companies', fn (Blueprint $table) => $table->string('mail_code', 20)->nullable()->unique());
        DB::unprepared(<<<'SQL'
            create table company_mail_codes (code varchar(20) primary key, company_id uuid not null);
            revoke all on company_mail_codes from public, accounts_app;

            create or replace function remember_mail_code() returns trigger language plpgsql security definer set search_path = public as $$
            begin
                if new.mail_code is not null then
                    insert into company_mail_codes (code, company_id) values (new.mail_code, new.id) on conflict do nothing;
                end if;
                return new;
            end $$;
            create trigger companies_remember_mail_code after insert or update of mail_code on companies for each row execute function remember_mail_code();

            create or replace function company_for_mail_code(wanted text) returns uuid language sql security definer set search_path = public stable as
            $$ select company_id from company_mail_codes where code = wanted $$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('drop trigger if exists companies_remember_mail_code on companies; drop function if exists remember_mail_code(); drop function if exists company_for_mail_code(text); drop table if exists company_mail_codes;');
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('mail_code'));
        foreach (['payback_items', 'paybacks', 'advances'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
