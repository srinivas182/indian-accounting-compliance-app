<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Company\CompanyContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CompanyContext::class);
    }

    public function boot(): void
    {
        // Mistakes such as slow repeated queries or unknown fields fail while building.
        Model::shouldBeStrict(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // A reopened connection has lost its company. Give it back.
        Event::listen(function (ConnectionEstablished $event): void {
            if ($event->connectionName === config('database.default')) {
                app(CompanyContext::class)->applyTo($event->connection);
            }
        });

        // Every background job starts with no company and must choose its own.
        Event::listen(function (JobProcessing $event): void {
            if ($event->connectionName !== 'sync') {
                app(CompanyContext::class)->clear();
            }
        });
    }
}
