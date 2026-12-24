<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Identity\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The HQ pages. The list is in the settings of the server, so nobody can add themselves from inside the app. */
final class OnlyOurTeam
{
    public static function has(?User $user): bool
    {
        $ours = (array) config('plans.hq');

        return $user !== null && (($user->mobile !== null && in_array($user->mobile, $ours, true)) || ($user->email !== null && in_array($user->email, $ours, true)));
    }

    public function handle(Request $request, Closure $next): Response
    {
        // "Not found", so that nobody learns that the page exists.
        abort_unless(self::has($request->user()), 404);

        return $next($request);
    }
}
