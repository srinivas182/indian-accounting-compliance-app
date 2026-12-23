<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Support\CurrentMember;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Use as "may:see_bank" on a route. The person needs any one of the listed abilities. */
final readonly class RequireAbility
{
    public function __construct(private CurrentMember $member) {}

    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        abort_unless(array_any($abilities, fn (string $ability): bool => $this->member->may(Ability::from($ability))), 403);

        return $next($request);
    }
}
