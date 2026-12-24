<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\OnlyOurTeam;
use App\Modules\Bank\Listeners\MatchNewEntry;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Dashboard\Books;
use App\Modules\Documents\Reading\BillReader;
use App\Modules\Documents\Reading\HelpedBillReader;
use App\Modules\Documents\Reading\RuleBillReader;
use App\Modules\Expenses\Events\ExpenseSettled;
use App\Modules\Vouchers\Listeners\KeepVoucherRight;
use App\Support\Company\CompanyAwarePostgresConnector;
use App\Support\Company\CompanyContext;
use App\Support\India\GstLookup;
use App\Support\India\NoGstLookup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Horizon;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CompanyContext::class);
        $this->app->scoped(CurrentMember::class);
        $this->app->scoped(Books::class);
        $this->app->bind(GstLookup::class, NoGstLookup::class);
        $this->app->bind(BillReader::class, fn ($app) => $app->make(config('documents.reader') === 'ai' ? HelpedBillReader::class : RuleBillReader::class));
        $this->app->bind('db.connector.pgsql', CompanyAwarePostgresConnector::class);
    }

    public function boot(): void
    {
        // Mistakes such as slow repeated queries or unknown fields fail while building.
        Model::shouldBeStrict(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());

        Mail::extend('brevo', fn () => (new BrevoTransportFactory(null, HttpClient::create()))->create(
            new Dsn('brevo+api', 'default', (string) config('services.brevo.key')),
        ));

        Horizon::auth(fn (Request $request): bool => OnlyOurTeam::has($request->user()));
        Event::listen(ExpenseSettled::class, KeepVoucherRight::class);
        Event::listen(ExpenseSettled::class, MatchNewEntry::class);

        // Work that failed for good. Only what failed, never what was in it.
        Queue::failing(function (JobFailed $event): void {
            $to = config('app.alert_email');

            if (is_string($to) && $to !== '' && Cache::add('alert:'.$event->job->resolveName(), true, now()->addHour())) {
                rescue(fn () => Mail::raw("Work failed: {$event->job->resolveName()}\nWhy: ".get_class($event->exception)."\nSee ".url('/hq/queues'), fn ($mail) => $mail->to($to)->subject('Some work failed')), report: false);
            }
        });

        // Every background job starts with no company and must choose its own.
        Event::listen(function (JobProcessing $event): void {
            if ($event->connectionName !== 'sync') {
                app(CompanyContext::class)->clear();
                app(Books::class)->forget();
            }
        });
    }
}
