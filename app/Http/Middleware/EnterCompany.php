<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Models\Membership;
use App\Modules\Companies\Support\CurrentMember;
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
    public const PREVIEW = 'preview_membership';

    public function __construct(private CompanyContext $context, private CurrentMember $member) {}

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
        $this->member->set($membership);
        $this->preview($request, $membership);

        return $next($request);
    }

    /** The owner looks through another person's eyes. Nothing can be changed while looking. */
    private function preview(Request $request, Membership $owner): void
    {
        $id = $request->session()->get(self::PREVIEW);

        if (! is_string($id) || ! $owner->may(Ability::ManagePeople)) {
            return;
        }

        $other = Membership::query()->whereKey($id)->where('company_id', $owner->company_id)->whereNull('ended_at')->first();

        if ($other === null) {
            $request->session()->forget(self::PREVIEW);

            return;
        }

        $this->member->set($other, preview: true);
        abort_unless($request->isMethodSafe() || $request->routeIs('people.preview.stop'), 403, 'Stop the preview to make changes.');
    }
}
