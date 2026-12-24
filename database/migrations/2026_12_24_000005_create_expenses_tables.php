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
        Schema::create('categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->string('code', 40)->nullable(); // Set for the ones we give. Rules use it, so a rename breaks nothing.
            $table->string('group', 60);
            $table->string('name', 60);
            $table->string('kind', 20)->default('expense'); // expense, equipment, or transfer (not an expense)
            $table->boolean('is_private')->default(false); // Salaries: only people allowed to see salaries
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestampTz('hidden_at')->nullable();
            $table->timestampsTz();
            $table->unique(['company_id', 'code']);
            $table->unique(['company_id', 'name']);
        });
        DB::statement("alter table categories add constraint categories_kind_check check (kind in ('expense', 'equipment', 'transfer'))");
        CompanyTable::protect('categories');

        Schema::create('payees', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->string('name', 160);
            $table->string('match_name', 160); // The name in small letters without marks, so one shop is not saved twice.
            $table->string('gstin', 15)->nullable();
            $table->foreignUuid('category_id')->nullable()->constrained();
            $table->timestampsTz();
            $table->unique(['company_id', 'match_name']);
        });
        CompanyTable::protect('payees');

        Schema::create('expenses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('added_by')->constrained('users');
            $table->string('status', 20)->default('draft');
            $table->foreignUuid('payee_id')->nullable()->constrained();
            $table->foreignUuid('category_id')->nullable()->constrained();
            $table->date('spent_on')->nullable();
            $table->bigInteger('amount_paise')->nullable();
            $table->bigInteger('gst_paise')->nullable();
            $table->string('purpose', 300)->nullable();
            $table->string('paid_from', 20)->nullable(); // own, company, advance, or not_paid
            $table->string('paid_how', 20)->nullable(); // upi, card, cash, bank
            $table->string('reference', 60)->nullable();
            $table->string('bill_number', 60)->nullable();
            $table->string('no_bill_reason', 200)->nullable();
            $table->foreignUuid('split_from')->nullable();
            $table->string('came_from', 20)->default('website');
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->index(['company_id', 'spent_on']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'payee_id', 'amount_paise']);
        });
        DB::statement("alter table expenses add constraint expenses_status_check check (status in ('draft', 'waiting', 'approved', 'rejected'))");
        DB::statement("alter table expenses add constraint expenses_paid_from_check check (paid_from in ('own', 'company', 'advance', 'not_paid'))");
        DB::statement("alter table expenses add constraint expenses_paid_how_check check (paid_how in ('upi', 'card', 'cash', 'bank'))");
        DB::statement("alter table expenses add constraint expenses_complete_check check (status = 'draft' or (payee_id is not null and category_id is not null and spent_on is not null and amount_paise > 0 and paid_from is not null))");
        CompanyTable::protect('expenses');
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('payees');
        Schema::dropIfExists('categories');
    }
};
