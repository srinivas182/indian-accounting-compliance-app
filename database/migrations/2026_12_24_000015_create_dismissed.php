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
        // Suggestions the owner does not want to see again.
        Schema::create('dismissed', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->string('what', 160);
            $table->foreignUuid('by')->constrained('users');
            $table->timestampsTz();
        });
        DB::statement('create unique index dismissed_once on dismissed (company_id, what)');
        CompanyTable::protect('dismissed');
    }

    public function down(): void
    {
        Schema::dropIfExists('dismissed');
    }
};
