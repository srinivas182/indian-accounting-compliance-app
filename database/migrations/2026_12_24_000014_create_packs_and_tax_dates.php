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
        // A ZIP with an Excel index and every file. Made in the background and kept for 30 days.
        Schema::create('packs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('made_by')->constrained('users');
            $table->date('from_day');
            $table->date('to_day');
            $table->boolean('is_everything')->default(false);
            $table->boolean('has_salaries')->default(false); // Made for someone who may see salaries
            $table->boolean('is_complete')->default(false); // The month was closed
            $table->string('state', 10)->default('waiting'); // waiting, ready, failed
            $table->string('path')->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->unsignedInteger('files')->nullable();
            $table->timestampsTz();
            $table->index(['company_id', 'created_at']);
        });
        CompanyTable::protect('packs');

        Schema::create('tax_done', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->string('what', 60); // Such as gstr3b:2026-12
            $table->foreignUuid('done_by')->constrained('users');
            $table->timestampsTz();
        });
        DB::statement('create unique index tax_done_once on tax_done (company_id, what)');
        CompanyTable::protect('tax_done');
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_done');
        Schema::dropIfExists('packs');
    }
};
