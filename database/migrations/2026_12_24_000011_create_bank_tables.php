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
        Schema::create('money_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->string('kind', 10); // bank or card
            $table->string('name', 80);
            $table->string('last4', 4)->nullable(); // Never the full number
            $table->jsonb('columns')->nullable(); // Which column is which, remembered from the last file
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['company_id', 'name']);
        });
        DB::statement("alter table money_accounts add constraint money_accounts_kind_check check (kind in ('bank', 'card'))");
        CompanyTable::protect('money_accounts');

        Schema::create('statements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('account_id')->constrained('money_accounts');
            $table->foreignUuid('document_id')->constrained();
            $table->foreignUuid('added_by')->constrained('users');
            $table->string('status', 10)->default('checking'); // checking, added
            $table->date('from_day')->nullable();
            $table->date('to_day')->nullable();
            $table->bigInteger('opening_paise')->nullable();
            $table->bigInteger('closing_paise')->nullable();
            $table->boolean('balances')->nullable(); // Null when the file has no balance
            $table->unsignedInteger('new_lines')->default(0);
            $table->timestampsTz();
            $table->index(['company_id', 'account_id', 'to_day']);
        });
        CompanyTable::protect('statements');

        Schema::create('bank_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('account_id')->constrained('money_accounts');
            $table->foreignUuid('statement_id')->constrained();
            $table->date('dated');
            $table->unsignedInteger('position'); // The order in the bank's file
            $table->string('words', 500); // The bank's own words
            $table->string('reference', 80)->nullable();
            $table->bigInteger('amount_paise'); // Plus is money in, minus is money out
            $table->bigInteger('balance_paise')->nullable();
            $table->string('fingerprint', 64);
            $table->string('party', 120)->nullable(); // Who it was, read from the words
            $table->string('state', 10)->default('open'); // open, done
            $table->string('means', 20)->nullable(); // What it is: cost, sale, refund, transfer, loan, owner, interest, tax, other_income
            $table->foreignUuid('category_id')->nullable()->constrained();
            $table->string('sorted_by', 10)->nullable(); // rule, memory, person
            $table->jsonb('maybe')->nullable(); // A possible match that waits for Yes or No
            $table->jsonb('said_no')->nullable(); // What a person refused, so it is not asked again
            $table->timestampsTz();
            $table->unique(['account_id', 'fingerprint']);
            $table->index(['company_id', 'state', 'dated']);
            $table->index(['company_id', 'amount_paise']);
        });
        DB::statement("alter table bank_lines add constraint bank_lines_state_check check (state in ('open', 'done') and amount_paise <> 0)");
        CompanyTable::protect('bank_lines');

        Schema::create('bank_matches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('bank_line_id')->constrained();
            $table->string('subject_type', 20); // Expense, Receipt, Payback, Advance, BankLine
            $table->uuid('subject_id');
            $table->bigInteger('amount_paise');
            $table->foreignUuid('made_by')->nullable()->constrained('users'); // Null when a rule made it
            $table->string('was_paid_from', 20)->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();
            $table->index(['company_id', 'subject_type', 'subject_id']);
            $table->index('bank_line_id');
        });
        CompanyTable::protect('bank_matches');

        // "Lakshmi Pantry is always Pantry": learned from what people choose.
        Schema::create('party_memory', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->string('party', 120);
            $table->boolean('money_in');
            $table->string('means', 20);
            $table->foreignUuid('category_id')->nullable()->constrained();
            $table->timestampsTz();
            $table->unique(['company_id', 'party', 'money_in']);
        });
        CompanyTable::protect('party_memory');
    }

    public function down(): void
    {
        foreach (['party_memory', 'bank_matches', 'bank_lines', 'statements', 'money_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
