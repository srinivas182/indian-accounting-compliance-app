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
        Schema::create('customers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->string('name', 160);
            $table->string('email')->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->string('country', 2)->default('IN');
            $table->string('state_code', 2)->nullable();
            $table->string('address', 500)->nullable();
            $table->boolean('is_sez')->default(false);
            $table->string('currency', 3)->default('INR');
            $table->timestampsTz();
            $table->unique(['company_id', 'name']);
        });
        DB::statement("alter table customers add constraint customers_place_check check ((country = 'IN' and state_code is not null) or (country <> 'IN' and state_code is null and gstin is null and not is_sez))");
        CompanyTable::protect('customers');

        // Amounts are in the smallest unit of the invoice currency (paise, cents). total_inr_paise is for the books.
        Schema::create('invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->string('kind', 12)->default('invoice');
            $table->string('status', 12)->default('draft');
            $table->string('number', 16)->nullable(); // Rule 46 allows 16 letters
            $table->foreignUuid('customer_id')->constrained();
            $table->foreignUuid('against_id')->nullable(); // The invoice a note belongs to
            $table->date('dated');
            $table->date('due_on')->nullable();
            $table->string('supply', 20)->nullable();
            $table->string('currency', 3)->default('INR');
            $table->unsignedBigInteger('inr_rate_micros')->default(1_000_000); // Rupees for one unit, times a million
            $table->bigInteger('net')->default(0);
            $table->bigInteger('cgst')->default(0);
            $table->bigInteger('sgst')->default(0);
            $table->bigInteger('igst')->default(0);
            $table->bigInteger('total')->default(0);
            $table->bigInteger('total_inr_paise')->default(0);
            $table->string('reason', 200)->nullable(); // For notes
            $table->string('notes', 1000)->nullable();
            $table->string('po_number', 60)->nullable();
            $table->jsonb('shows')->nullable(); // Seller and buyer as printed. Frozen when final.
            $table->string('public_token', 48)->nullable()->unique();
            $table->foreignUuid('made_by')->constrained('users');
            $table->timestampTz('final_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('last_reminded_at')->nullable();
            $table->unsignedSmallInteger('reminders')->default(0);
            $table->timestampsTz();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status', 'dated']);
        });
        DB::statement("alter table invoices add constraint invoices_kind_check check (kind in ('invoice', 'credit_note', 'debit_note') and (kind = 'invoice') = (against_id is null))");
        DB::statement("alter table invoices add constraint invoices_final_check check (status = 'draft' or (status = 'final' and number is not null and supply is not null and shows is not null and total > 0))");
        DB::statement('alter table invoices add constraint invoices_adds_up check (total = net + cgst + sgst + igst)');
        CompanyTable::protect('invoices');

        Schema::create('invoice_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('description', 500);
            $table->string('sac', 8)->nullable();
            $table->unsignedInteger('quantity_thousandths');
            $table->string('unit', 20)->nullable();
            $table->bigInteger('rate');
            $table->unsignedInteger('gst_rate_hundredths')->default(0); // 18% is 1800
            $table->bigInteger('net');
            $table->bigInteger('cgst')->default(0);
            $table->bigInteger('sgst')->default(0);
            $table->bigInteger('igst')->default(0);
            $table->timestampsTz();
        });
        CompanyTable::protect('invoice_lines');

        // Money that came in for an invoice, and tax the customer cut from it.
        Schema::create('receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('invoice_id')->constrained();
            $table->date('dated');
            $table->bigInteger('settles'); // How much of the invoice it settles, in the invoice currency, with TDS
            $table->bigInteger('received_paise'); // Rupees that reached the bank
            $table->bigInteger('tds_paise')->default(0);
            $table->bigInteger('charges_paise')->default(0); // Bank or gateway charges
            $table->bigInteger('exchange_paise')->default(0); // Gain is plus, loss is minus
            $table->string('reference', 60)->nullable();
            $table->foreignUuid('recorded_by')->constrained('users');
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->index(['company_id', 'invoice_id']);
        });
        CompanyTable::protect('receipts');

        // A final invoice is a legal paper. The database refuses to change what it says, or to delete it.
        DB::unprepared(<<<'SQL'
            create or replace function keep_final_invoice() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' then
                    if old.status = 'final' then raise exception 'A final invoice cannot be deleted'; end if;
                    return old;
                end if;
                if old.status = 'final' and (new.status, new.kind, new.number, new.customer_id, new.against_id, new.dated, new.supply, new.currency, new.inr_rate_micros, new.net, new.cgst, new.sgst, new.igst, new.total, new.total_inr_paise, new.shows::text)
                    is distinct from (old.status, old.kind, old.number, old.customer_id, old.against_id, old.dated, old.supply, old.currency, old.inr_rate_micros, old.net, old.cgst, old.sgst, old.igst, old.total, old.total_inr_paise, old.shows::text) then
                    raise exception 'A final invoice cannot be changed';
                end if;
                return new;
            end $$;
            create trigger invoices_keep_final before update or delete on invoices for each row execute function keep_final_invoice();

            create or replace function keep_final_invoice_lines() returns trigger language plpgsql as $$
            begin
                if exists (select 1 from invoices where id = coalesce(old.invoice_id, new.invoice_id) and status = 'final') then
                    raise exception 'A final invoice cannot be changed';
                end if;
                return coalesce(new, old);
            end $$;
            create trigger invoice_lines_keep_final before insert or update or delete on invoice_lines for each row execute function keep_final_invoice_lines();
        SQL);
    }

    public function down(): void
    {
        foreach (['receipts', 'invoice_lines', 'invoices', 'customers'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::unprepared('drop function if exists keep_final_invoice(); drop function if exists keep_final_invoice_lines();');
    }
};
