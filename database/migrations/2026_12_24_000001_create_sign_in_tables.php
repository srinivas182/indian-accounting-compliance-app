<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_codes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('contact'); // The mobile or email being signed in with.
            $table->string('channel', 20); // How the code travelled.
            $table->string('code_hash', 64);
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            $table->timestampsTz();
            $table->index(['contact', 'created_at']);
        });

        Schema::create('devices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained();
            $table->string('token_hash', 64)->unique();
            $table->string('name', 80);
            $table->timestampTz('remembered_until')->nullable();
            $table->timestampTz('last_used_at');
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
        Schema::dropIfExists('login_codes');
    }
};
