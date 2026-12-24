<?php

declare(strict_types=1);

use App\Modules\Approvals\Jobs\RemindApprovals;
use App\Modules\DailyNote\SendDailyNote;
use App\Modules\Identity\Models\LoginCode;
use App\Modules\Invoices\Jobs\RemindCustomers;
use App\Modules\Packs\Jobs\RemoveOldPacks;
use App\Modules\Review\SendMonthlyReview;
use App\Support\Company\ForEachCompany;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => app(ForEachCompany::class)->run(fn (string $id) => RemindApprovals::dispatch($id)))->hourly()->name('remind approvals')->onOneServer();
Schedule::call(fn () => app(ForEachCompany::class)->run(fn (string $id) => RemindCustomers::dispatch($id)))->dailyAt('10:00')->timezone('Asia/Kolkata')->name('remind customers')->onOneServer();
Schedule::call(fn () => app(ForEachCompany::class)->run(fn (string $id) => SendDailyNote::dispatch($id)))->dailyAt('09:30')->days([1, 2, 3, 4, 5, 6])->timezone('Asia/Kolkata')->name('daily note')->onOneServer();
Schedule::call(fn () => app(ForEachCompany::class)->run(fn (string $id) => RemoveOldPacks::dispatch($id)))->dailyAt('03:30')->timezone('Asia/Kolkata')->name('remove old packs')->onOneServer();
Schedule::call(fn () => app(ForEachCompany::class)->run(fn (string $id) => SendMonthlyReview::dispatch($id)))->monthlyOn(5, '10:30')->timezone('Asia/Kolkata')->name('monthly review')->onOneServer();
Schedule::command('model:prune', ['--model' => [LoginCode::class]])->daily();
