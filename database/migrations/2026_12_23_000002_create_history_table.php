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
        Schema::create('history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->foreignUuid('user_id')->nullable()->constrained();
            $table->string('action', 80);
            $table->string('subject_type', 80);
            $table->uuid('subject_id');
            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();
            $table->timestampTz('created_at');
            $table->index(['company_id', 'created_at']);
            $table->index(['company_id', 'subject_type', 'subject_id']);
        });

        CompanyTable::protect('history');

        // Add only. Changing or deleting is refused for every login, also the owner of the table.
        DB::unprepared(<<<'SQL'
            create or replace function refuse_history_change() returns trigger language plpgsql as $$
            begin
                raise exception 'History cannot be changed or deleted';
            end $$;

            create trigger history_is_add_only
                before update or delete or truncate on history
                for each statement execute function refuse_history_change();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('history');
        DB::statement('drop function if exists refuse_history_change()');
    }
};
