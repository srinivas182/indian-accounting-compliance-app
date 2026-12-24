<?php

declare(strict_types=1);

namespace App\Modules\Companies\Http;

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\DailyNote\WorkList;
use App\Modules\Months\Models\ClosedMonth;
use App\Support\Company\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Goes straight to the only company. With several, it shows what waits in each: a CA's clients, or an owner's companies. */
final readonly class ChooseCompany
{
    public function __construct(private CompanyContext $context, private WorkList $work) {}

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $companies = Company::query()->orderBy('name')->get(['id', 'name']);

        if ($companies->count() < 2) {
            return $companies->isEmpty() ? to_route('setup') : to_route('company.home', $companies->sole()->id);
        }

        $list = $companies->map(fn (Company $c): array => $this->context->run($c->id, function () use ($c, $request): array {
            $me = Membership::query()->where('company_id', $c->id)->where('user_id', $request->user()?->id)->whereNull('ended_at')->sole();
            $work = $this->work->for($me);

            return [
                'id' => $c->id, 'name' => $c->name, 'role' => $me->role->label(), 'waiting' => array_sum(array_column($work, 'count')), 'first' => $work[0]['text'] ?? null,
                'closedTo' => ClosedMonth::query()->whereNull('opened_at')->orderByDesc('month')->first()?->month->format('F Y'),
            ];
        }))->sortByDesc('waiting')->values()->all();

        return Inertia::render('choose-company', ['companies' => $list]);
    }
}
