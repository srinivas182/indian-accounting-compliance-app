<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Companies\Models\Membership;
use App\Support\Company\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opens the company named in the address, only for its current members.
 * Everyone else gets "not found", so an address never confirms that a company exists.
 */
final readonly class EnterCompany
{
    public function __construct(private CompanyContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $companyId = (string) $request->route('company');
        abort_unless(Str::isUuid($companyId), 404);

        $membership = Membership::query()
            ->where('company_id', $companyId)
            ->where('user_id', $request->user()?->id)
            ->whereNull('ended_at')
            ->first();

        abort_if($membership === null, 404);

        $this->context->enter($companyId);
        $request->attributes->set('membership', $membership);

        return $next($request);
    }
}
