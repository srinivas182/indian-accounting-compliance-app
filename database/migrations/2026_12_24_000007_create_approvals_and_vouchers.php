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
        Schema::table('expenses', function (Blueprint $table): void {
            $table->timestampTz('asked_at')->nullable(); // When approval was asked for
            $table->timestampTz('reminded_at')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users');
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
        });

        Schema::create('approval_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('expense_id')->constrained();
            $table->foreignUuid('user_id')->constrained();
            $table->string('token_hash', 64)->unique();
            $table->bigInteger('amount_paise'); // What the person was asked. A changed amount needs a new link.
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            $table->timestampsTz();
        });
        CompanyTable::protect('approval_links');

        Schema::create('comments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->string('subject_type', 40);
            $table->uuid('subject_id');
            $table->foreignUuid('user_id')->constrained();
            $table->text('body');
            $table->timestampsTz();
            $table->index(['company_id', 'subject_type', 'subject_id']);
        });
        CompanyTable::protect('comments');

        // One row for each running number, such as vouchers in 2026-27. The row is locked while a number is taken.
        Schema::create('number_series', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->string('kind', 30);
            $table->string('year', 7);
            $table->unsignedInteger('last')->default(0);
            $table->timestampsTz();
            $table->unique(['company_id', 'kind', 'year']);
        });
        CompanyTable::protect('number_series');

        Schema::create('vouchers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('expense_id')->constrained();
            $table->string('number', 30);
            $table->date('dated');
            $table->jsonb('shows'); // Exactly what is printed. It does not change when a shop is renamed later.
            $table->timestampTz('ended_at')->nullable();
            $table->string('ended_why', 40)->nullable(); // bill_arrived, changed, cancelled
            $table->timestampsTz();
            $table->unique(['company_id', 'number']);
        });
        DB::statement('create unique index vouchers_one_live on vouchers (expense_id) where ended_at is null');
        CompanyTable::protect('vouchers');
    }

    public function down(): void
    {
        foreach (['vouchers', 'number_series', 'comments', 'approval_links'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn(['asked_at', 'reminded_at', 'decided_at', 'decision_note']);
        });
    }
};
