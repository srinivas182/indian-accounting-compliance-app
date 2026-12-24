<?php

declare(strict_types=1);

use App\Support\Company\CompanyTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->date('due_on')->nullable(); // For a bill that is not paid yet
        });

        // Where a provider wants the money. Only a hash and the last 4 digits, to warn when it changes.
        Schema::table('payees', function (Blueprint $table): void {
            $table->string('pay_to_hash', 64)->nullable();
            $table->string('pay_to_last4', 4)->nullable();
        });

        // The bank's certificate for foreign money (FIRA or FIRC)
        Schema::table('receipts', fn (Blueprint $table) => $table->foreignUuid('fira_id')->nullable()->constrained('documents'));

        Schema::create('salary_sheets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('document_id')->constrained();
            $table->foreignUuid('added_by')->constrained('users');
            $table->date('month'); // The first day of the month the salaries are for
            $table->unsignedInteger('people');
            $table->bigInteger('total_paise');
            $table->jsonb('rows'); // Name and amount paid
            $table->timestampTz('removed_at')->nullable();
            $table->timestampsTz();
            $table->index(['company_id', 'month']);
        });
        CompanyTable::protect('salary_sheets');
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_sheets');
        Schema::table('receipts', fn (Blueprint $table) => $table->dropConstrainedForeignId('fira_id'));
        Schema::table('payees', fn (Blueprint $table) => $table->dropColumn(['pay_to_hash', 'pay_to_last4']));
        Schema::table('expenses', fn (Blueprint $table) => $table->dropColumn('due_on'));
    }
};
