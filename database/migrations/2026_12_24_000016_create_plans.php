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
        // The same for all companies. Our team changes them on the HQ page.
        Schema::create('plans', function (Blueprint $table): void {
            $table->string('code', 20)->primary();
            $table->string('name', 40);
            $table->string('for_whom', 160);
            $table->bigInteger('price_paise')->nullable(); // For a month, before GST. Nothing: "talk to us"
            $table->unsignedInteger('entries')->nullable(); // Bills and expenses a month. Nothing: no limit
            $table->unsignedSmallInteger('position');
            $table->timestampsTz();
        });
        // Prices are open on purpose. They are decided after talking to owners.
        DB::table('plans')->insert(array_map(fn (array $p): array => [...$p, 'created_at' => now(), 'updated_at' => now()], [
            ['code' => 'free', 'name' => 'Free', 'for_whom' => 'To try it, or for a very small company', 'price_paise' => 0, 'entries' => 30, 'position' => 1],
            ['code' => 'starter', 'name' => 'Starter', 'for_whom' => 'For a small company with a few people', 'price_paise' => null, 'entries' => 200, 'position' => 2],
            ['code' => 'business', 'name' => 'Business', 'for_whom' => 'For a growing company', 'price_paise' => null, 'entries' => null, 'position' => 3],
        ]));

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->unique()->constrained();
            $table->string('plan_code', 20);
            $table->foreign('plan_code')->references('code')->on('plans');
            $table->boolean('is_trial')->default(false);
            $table->date('until')->nullable(); // The last paid day. Nothing: no end
            $table->timestampsTz();
        });
        CompanyTable::protect('subscriptions');

        Schema::create('plan_payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained();
            $table->string('plan_code', 20);
            $table->unsignedSmallInteger('months');
            $table->bigInteger('amount_paise'); // With GST
            $table->string('state', 10)->default('waiting'); // waiting, paid
            $table->string('link_id', 60)->nullable();
            $table->string('link_url')->nullable();
            $table->string('reference', 80)->nullable(); // The payment ID of Razorpay, or a bank reference
            $table->foreignUuid('recorded_by')->nullable()->constrained('users');
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();
            $table->index(['company_id', 'created_at']);
        });
        CompanyTable::protect('plan_payments');
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
    }
};
