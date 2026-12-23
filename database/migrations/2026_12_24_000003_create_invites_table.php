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
        Schema::create('invites', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('invited_by')->constrained('users');
            $table->string('name', 80);
            $table->string('contact');
            $table->string('role', 20);
            $table->string('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("alter table invites add constraint invites_role_check check (role in ('owner', 'accountant', 'staff', 'ca'))");
        DB::statement('create unique index invites_one_open on invites (company_id, contact) where used_at is null and cancelled_at is null');
        CompanyTable::protect('invites');
    }

    public function down(): void
    {
        Schema::dropIfExists('invites');
    }
};
