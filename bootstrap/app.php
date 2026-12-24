<?php

declare(strict_types=1);

use App\Http\Middleware\CheckDevice;
use App\Http\Middleware\EnterCompany;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\OnlyOurTeam;
use App\Http\Middleware\RequireAbility;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\StartCompanyContext;
use App\Http\Middleware\StopWhenPlanEnded;
use App\Modules\Months\MonthIsClosed;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only behind a load balancer of our own. Otherwise anyone could pretend to have another address.
        is_string(env('TRUSTED_PROXIES')) && env('TRUSTED_PROXIES') !== '' && $middleware->trustProxies(at: explode(',', env('TRUSTED_PROXIES')));
        $middleware->web(append: [
            SecurityHeaders::class,
            CheckDevice::class,
            StartCompanyContext::class,
            HandleInertiaRequests::class,
        ]);
        // A remembered device must be signed in before Laravel asks "is this person signed in?".
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: CheckDevice::class);
        $middleware->redirectGuestsTo('/');
        $middleware->redirectUsersTo('/home');
        $middleware->preventRequestForgery(except: ['hooks/*']);
        $middleware->alias(['company' => EnterCompany::class, 'may' => RequireAbility::class, 'hq' => OnlyOurTeam::class, 'plan' => StopWhenPlanEnded::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Caught by some pages already. Everywhere else the person sees the reason, and nothing was saved.
        $exceptions->dontReport(MonthIsClosed::class);
        $exceptions->render(fn (MonthIsClosed $e, Request $request) => $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 422) : back()->withErrors(['month' => $e->getMessage()])->with('done', $e->getMessage()));

        // Every problem page says what happened and gives one way to go on.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request): Response {
            $status = $response->getStatusCode();

            if ($status === 419) {
                return back()->with('done', 'The page was open for a long time. Please try again.');
            }

            if ($request->expectsJson() || ! in_array($status, [403, 404, 429, 500, 503], true) || (config('app.debug') && $status === 500)) {
                return $response;
            }

            return Inertia::render('problem', ['status' => $status])->toResponse($request)->setStatusCode($status);
        });
    })->create();
