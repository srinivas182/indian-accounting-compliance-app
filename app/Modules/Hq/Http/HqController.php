<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http;

use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\Expenses\Models\Expense;
use App\Modules\History\Models\HistoryEntry;
use App\Modules\Identity\Support\Contact;
use App\Modules\Plans\Models\Plan;
use App\Modules\Plans\Models\PlanPayment;
use App\Modules\Plans\PlanState;
use App\Support\Company\CompanyContext;
use App\Support\Company\ForEachCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * For our own team: who uses the app and which plan they have. It never shows a customer's money, bills, invoices or people,
 * only counts. Each change is written in the history of that company, where its owner can see it.
 *
 * ponytail: opens each company one by one. Keep the counts in a table of their own above about 500 companies.
 */
final readonly class HqController
{
    public function __construct(private CompanyContext $context, private ForEachCompany $each, private PlanState $state) {}

    public function index(): Response
    {
        $companies = [];
        $this->each->run(function (string $id) use (&$companies): void {
            $companies[] = $this->context->run($id, fn (): array => $this->one($id));
        });
        usort($companies, fn (array $a, array $b): int => $b['since'] <=> $a['since']);

        return Inertia::render('hq/index', [
            'companies' => array_map(fn (array $c): array => [...$c, 'since' => date('j M Y', (int) strtotime($c['since']))], $companies),
            'plans' => Plan::query()->orderBy('position')->get()->map(fn (Plan $p): array => ['code' => $p->code, 'name' => $p->name, 'pricePaise' => $p->price_paise, 'entries' => $p->entries])->all(),
            'work' => ['waiting' => rescue(fn (): int => Queue::size(), 0, false), 'failed' => DB::table('failed_jobs')->count()],
            'enforced' => config('plans.enforced') === true,
        ]);
    }

    public function setPlan(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate(['plan' => ['required', Rule::exists(Plan::class, 'code')], 'until' => ['nullable', 'date_format:Y-m-d', 'after:2026-01-01']], ['plan.*' => 'Choose a plan.', 'until.*' => 'Check the date.']);
        $this->inside($id, fn () => $this->state->set($data['plan'], $data['until'] ?? null, $request->user()?->id));

        return back()->with('done', 'Plan changed.');
    }

    /** Money that came by bank transfer. */
    public function payment(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate(['plan' => ['required', Rule::exists(Plan::class, 'code')], 'months' => ['required', 'integer', 'min:1', 'max:36'], 'amount_paise' => ['required', 'integer', 'min:1', 'max:100000000000'], 'reference' => ['required', 'string', 'max:80']], ['amount_paise.*' => 'Enter the amount that came.', 'reference.*' => 'Enter the bank reference.', 'months.*' => 'Enter the months, 1 to 36.', 'plan.*' => 'Choose a plan.']);
        $this->inside($id, fn () => $this->state->paid(PlanPayment::create(['plan_code' => $data['plan'], 'months' => $data['months'], 'amount_paise' => $data['amount_paise']])->id, $data['reference'], $request->user()?->id));

        return back()->with('done', 'Payment added, and the plan is longer.');
    }

    public function price(Request $request, string $code): RedirectResponse
    {
        $data = $request->validate(['price_paise' => ['nullable', 'integer', 'min:0', 'max:1000000000'], 'entries' => ['nullable', 'integer', 'min:1', 'max:1000000']], ['price_paise.*' => 'Check the price.', 'entries.*' => 'Check the number.']);
        Plan::query()->findOrFail($code)->update(['price_paise' => $data['price_paise'] ?? null, 'entries' => $data['entries'] ?? null]);

        return back()->with('done', 'Saved. New payments use this price.');
    }

    /** @return array<string, mixed> */
    private function one(string $id): array
    {
        $company = Company::query()->findOrFail($id);
        $people = Membership::query()->with('user')->where('company_id', $id)->whereNull('ended_at')->orderBy('created_at')->get();
        $owner = $people->firstWhere('role', Role::Owner)?->user;

        return [
            'id' => $id, 'name' => $company->name, 'since' => (string) $company->created_at, 'owner' => $owner?->name, 'contact' => Contact::pretty($owner->mobile ?? $owner?->email), 'people' => $people->count(),
            'entries' => Expense::query()->where('created_at', '>', now()->subDays(30))->count(), 'lastUsed' => HistoryEntry::query()->latest('created_at')->first()?->created_at?->diffForHumans(), 'plan' => $this->state->view(),
        ];
    }

    private function inside(string $id, callable $work): void
    {
        $this->context->run($id, function () use ($id, $work): void {
            Company::query()->findOrFail($id);
            DB::transaction($work(...));
        });
    }
}
