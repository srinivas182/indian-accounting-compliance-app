<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Dashboard\Books;
use App\Support\Company\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Tells the database who is signed in, and always clears it afterwards. */
final readonly class StartCompanyContext
{
    public function __construct(private CompanyContext $context, private CurrentMember $member, private Books $books) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $this->context->actAs($user->id);

        try {
            return $next($request);
        } finally {
            $this->context->clear();
            $this->member->clear();
            $this->books->forget();
        }
    }
}
