<?php

declare(strict_types=1);

use App\Modules\Approvals\Jobs\RemindApprovals;
use App\Modules\Identity\Models\LoginCode;
use App\Modules\Invoices\Jobs\RemindCustomers;
use App\Support\Company\ForEachCompany;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => app(ForEachCompany::class)->run(fn (string $id) => RemindApprovals::dispatch($id)))->hourly()->name('remind approvals')->onOneServer();
Schedule::call(fn () => app(ForEachCompany::class)->run(fn (string $id) => RemindCustomers::dispatch($id)))->dailyAt('10:00')->timezone('Asia/Kolkata')->name('remind customers')->onOneServer();
Schedule::command('model:prune', ['--model' => [LoginCode::class]])->daily();
