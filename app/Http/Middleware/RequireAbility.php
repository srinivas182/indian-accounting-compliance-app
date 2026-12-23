<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Models\Membership;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Use as "may:see_bank" on a route. The person needs any one of the listed abilities. */
final class RequireAbility
{
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $membership = $request->attributes->get('membership');
        $allowed = $membership instanceof Membership
            && array_any($abilities, fn (string $ability): bool => $membership->may(Ability::from($ability)));

        abort_unless($allowed, 403);

        return $next($request);
    }
}
