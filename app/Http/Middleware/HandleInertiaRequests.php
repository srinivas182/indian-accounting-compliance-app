<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Companies\Support\Menu;
use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'done' => fn () => $request->session()->get('done'),
            'undo' => fn () => $request->session()->get('undo'),
            'app' => ['name' => config('app.name')],
            'shell' => fn (): ?array => $this->shell(),
        ];
    }

    /** @return array<string, mixed>|null the frame of the page, once a company is open */
    private function shell(): ?array
    {
        $member = app(CurrentMember::class);

        if (! $member->isKnown()) {
            return null;
        }

        $membership = $member->get();
        $company = Company::query()->findOrFail($membership->company_id);

        return [
            'company' => $company->only('id', 'name'),
            'hasMore' => Membership::query()->where('user_id', request()->user()?->id)->whereNull('ended_at')->where('company_id', '!=', $company->id)->exists(),
            'person' => $membership->loadMissing('user')->user->name,
            'role' => $membership->role->label(),
            'can' => array_map(fn ($ability) => $ability->value, $membership->abilities()),
            'preview' => $member->isPreview(),
            'menu' => app(Menu::class)->for($membership),
        ];
    }
}
