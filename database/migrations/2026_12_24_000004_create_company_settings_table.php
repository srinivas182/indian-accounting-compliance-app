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
        // A change adds a row with the time it starts. Old rows stay, so an old entry keeps its old rule.
        Schema::create('company_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->string('key', 60);
            $table->jsonb('value')->nullable();
            $table->timestampTz('starts_at', 6);
            $table->timestampsTz();
            $table->index(['company_id', 'key', 'starts_at']);
        });
        CompanyTable::protect('company_settings');
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
