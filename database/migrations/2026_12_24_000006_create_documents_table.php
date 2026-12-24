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
        Schema::create('documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('added_by')->nullable()->constrained('users');
            $table->string('path');
            $table->string('preview_path')->nullable();
            $table->string('name', 200);
            $table->string('mime', 60);
            $table->unsignedInteger('bytes');
            $table->string('sha256', 64);
            $table->string('look', 16)->nullable(); // A short print of how a picture looks, to find the same bill in another photo.
            $table->string('reading', 20)->default('waiting'); // waiting, done, failed
            $table->jsonb('facts')->nullable();
            $table->timestampsTz();
            $table->index(['company_id', 'sha256']);
        });
        CompanyTable::protect('documents');

        Schema::table('expenses', fn (Blueprint $table) => $table->foreignUuid('bill_id')->nullable()->constrained('documents'));
    }

    public function down(): void
    {
        Schema::table('expenses', fn (Blueprint $table) => $table->dropConstrainedForeignId('bill_id'));
        Schema::dropIfExists('documents');
    }
};
