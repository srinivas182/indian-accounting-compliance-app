<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Plans\PlanState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** After a plan ended, a company can still read, download, pay and talk. It cannot add or change. */
final readonly class StopWhenPlanEnded
{
    private const STILL_WORKS = ['c/*/plan*', 'c/*/close/packs', 'c/*/questions*', 'c/*/you*', 'c/*/people/preview/*', 'c/*/ask'];

    public function __construct(private PlanState $state) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() || $request->is(self::STILL_WORKS) || ! $this->state->isReadOnly()) {
            return $next($request);
        }

        return back()->withErrors(['plan' => $this->state->why()])->with('done', $this->state->why());
    }
}
