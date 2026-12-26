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
        // What a person is told, also inside "Ask me". The email or WhatsApp message goes out as before.
        Schema::create('notices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('user_id')->constrained();
            $table->string('title', 250);
            $table->jsonb('lines');
            $table->jsonb('choices'); // Buttons that the bot understands, such as "yes:{expense}:{paise}"
            $table->text('url')->nullable();
            $table->string('url_label', 60)->nullable();
            $table->timestampTz('hidden_at')->nullable();
            $table->timestampsTz();
            $table->index(['company_id', 'user_id', 'created_at']);
        });
        CompanyTable::protect('notices');
    }

    public function down(): void
    {
        Schema::dropIfExists('notices');
    }
};
