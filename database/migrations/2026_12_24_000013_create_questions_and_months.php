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
        // A question is a task with one owner and a due date. Answers are kept in "comments".
        Schema::create('questions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->string('subject_type', 40)->nullable(); // Expense, Invoice, BankLine, or nothing for a general question
            $table->uuid('subject_id')->nullable();
            $table->string('about', 200); // What a person reads, such as "₹2,400 to City Computers"
            $table->date('month')->nullable();
            $table->text('body');
            $table->foreignUuid('asked_by')->constrained('users');
            $table->foreignUuid('assigned_to')->constrained('users');
            $table->date('due_on');
            $table->string('state', 10)->default('open'); // open, answered, closed
            $table->timestampTz('answered_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index(['company_id', 'state', 'assigned_to']);
            $table->index(['company_id', 'subject_type', 'subject_id']);
        });
        DB::statement("alter table questions add constraint questions_state_check check (state in ('open', 'answered', 'closed'))");
        CompanyTable::protect('questions');

        Schema::create('closed_months', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->date('month'); // The first day
            $table->foreignUuid('closed_by')->constrained('users');
            $table->text('note')->nullable(); // Why something is still missing
            $table->jsonb('missing'); // What was missing when it was closed
            $table->foreignUuid('opened_by')->nullable()->constrained('users');
            $table->timestampTz('opened_at')->nullable();
            $table->text('open_reason')->nullable();
            $table->timestampsTz();
        });
        DB::statement('create unique index closed_months_one_live on closed_months (company_id, month) where opened_at is null');
        CompanyTable::protect('closed_months');
    }

    public function down(): void
    {
        Schema::dropIfExists('closed_months');
        Schema::dropIfExists('questions');
    }
};
