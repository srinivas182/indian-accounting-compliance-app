<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('gstin', 15)->nullable()->unique();
            $table->string('pan', 10)->nullable();
            $table->string('state_code', 2)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('gst_kind', 20)->default('none');
            $table->string('sells', 20)->default('services');
            $table->unsignedSmallInteger('setup_step')->nullable(); // Null when setup is finished.
        });
        Schema::table('memberships', function (Blueprint $table): void {
            $table->jsonb('allowed')->default('[]'); // Extra permissions the owner switched on.
            $table->bigInteger('approve_limit_paise')->default(0);
        });
        DB::statement("alter table companies add constraint companies_gst_kind_check check (gst_kind in ('none', 'regular', 'composition') and (gst_kind = 'none') = (gstin is null))");
        DB::statement("alter table companies add constraint companies_sells_check check (sells in ('services', 'products', 'both'))");
    }

    public function down(): void
    {
        Schema::table('memberships', fn (Blueprint $table) => $table->dropColumn(['allowed', 'approve_limit_paise']));
        DB::statement('alter table companies drop constraint companies_gst_kind_check, drop constraint companies_sells_check');
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['gstin', 'pan', 'state_code', 'address', 'gst_kind', 'sells', 'setup_step']));
    }
};
