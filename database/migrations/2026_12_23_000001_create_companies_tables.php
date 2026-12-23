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
        Schema::create('companies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->timestampsTz();
        });

        Schema::create('memberships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('user_id')->constrained();
            $table->string('role', 20);
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();
            $table->unique(['company_id', 'user_id']);
            $table->index('user_id');
        });

        DB::statement("alter table memberships add constraint memberships_role_check check (role in ('owner', 'accountant', 'staff', 'ca'))");

        $company = CompanyTable::CURRENT_COMPANY;
        $user = CompanyTable::CURRENT_USER;

        CompanyTable::enable('memberships');
        DB::statement("create policy company_only on memberships using (company_id = {$company}) with check (company_id = {$company})");
        DB::statement("create policy own_rows_to_read on memberships for select using (user_id = {$user})");

        CompanyTable::enable('companies');
        DB::statement("create policy company_only on companies using (id = {$company}) with check (id = {$company})");
        DB::statement("create policy members_to_read on companies for select using (exists (select 1 from memberships m where m.company_id = companies.id and m.user_id = {$user} and m.ended_at is null))");
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('companies');
    }
};
