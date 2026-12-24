<?php

declare(strict_types=1);

namespace App\Modules\Plans;

use App\Modules\Companies\Models\Company;
use App\Modules\Expenses\Models\Expense;
use App\Modules\History\History;
use App\Modules\Plans\Models\Plan;
use App\Modules\Plans\Models\PlanPayment;
use App\Modules\Plans\Models\Subscription;
use App\Support\Company\CompanyContext;
use App\Support\Money\Money;
use App\Support\Money\Rupees;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The plan of the open company. When a plan ends, nothing is lost or locked away: everything can still be
 * read and downloaded. Only adding and changing stops, and only after the extra days.
 */
final readonly class PlanState
{
    public function __construct(private CompanyContext $context, private History $history) {}

    /** Every company has one. A new company starts with a trial of the largest plan. */
    public function current(): Subscription
    {
        $company = Company::query()->findOrFail($this->context->requireCompanyId());

        return Subscription::query()->with('plan')->first() ?? Subscription::query()->firstOrCreate([], [
            'plan_code' => 'business', 'is_trial' => true, 'until' => CarbonImmutable::parse($company->created_at)->addDays((int) config('plans.trial_days'))->toDateString(),
        ])->load('plan');
    }

    /** @return 'good'|'late'|'ended' "late" is the extra time after the last paid day */
    public function state(): string
    {
        $until = $this->current()->until?->toDateString();
        $today = CarbonImmutable::now('Asia/Kolkata');

        return match (true) {
            $until === null || $until >= $today->toDateString() => 'good', $until >= $today->subDays((int) config('plans.grace_days'))->toDateString() => 'late', default => 'ended',
        };
    }

    public function isReadOnly(): bool
    {
        return config('plans.enforced') === true && $this->state() === 'ended';
    }

    public function why(): string
    {
        return "Your plan ended on {$this->current()->until?->format('j F Y')}. You can still see and download everything. Renew it to add or change things.";
    }

    /** Bills and expenses added this month. A limit is never a wall: the page only says so. */
    public function used(): int
    {
        return Expense::query()->whereNull('cancelled_at')->where('created_at', '>=', CarbonImmutable::now('Asia/Kolkata')->startOfMonth())->count();
    }

    /** With GST. Null when this plan has no price yet. */
    public static function price(Plan $plan, int $months): ?int
    {
        return $plan->price_paise === null ? null : $plan->price_paise * $months + Money::share($plan->price_paise * $months, (int) config('plans.gst'), 10_000);
    }

    /** Adds the paid months. Paying early never loses a day. The same payment never counts twice. */
    public function paid(string $paymentId, ?string $reference, ?string $by = null): void
    {
        DB::transaction(function () use ($paymentId, $reference, $by): void {
            $payment = PlanPayment::query()->lockForUpdate()->findOrFail($paymentId);

            if ($payment->state === 'paid') {
                return;
            }

            $payment->update(['state' => 'paid', 'paid_at' => now(), 'reference' => $reference, 'recorded_by' => $by]);
            $now = $this->current();
            $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
            // Days left of a trial are added too.
            $from = $now->until === null || $now->until->toDateString() < $today->toDateString() ? $today->subDay() : CarbonImmutable::parse($now->until->toDateString());
            $now->update(['plan_code' => $payment->plan_code, 'is_trial' => false, 'until' => $from->addMonthsNoOverflow($payment->months)->toDateString()]);
            $this->history->record('plan.paid', $payment, after: ['name' => $now->load('plan')->plan->name, 'amount_paise' => $payment->amount_paise, 'until' => $now->until?->format('j F Y')], byUserId: $by);
        });
    }

    public function set(string $planCode, ?string $until, ?string $by): void
    {
        $now = $this->current();
        $plan = Plan::query()->findOrFail($planCode);
        $now->update(['plan_code' => $plan->code, 'until' => $until, 'is_trial' => false]);
        $this->history->record('plan.changed', $now, after: ['name' => $plan->name, 'until' => $until === null ? 'no end' : CarbonImmutable::parse($until)->format('j F Y')], byUserId: $by);
    }

    /** @return array<string, mixed> for the pages */
    public function view(): array
    {
        $now = $this->current();

        return [
            'code' => $now->plan_code, 'name' => $now->plan->name, 'isTrial' => $now->is_trial, 'until' => $now->until?->format('j F Y'), 'state' => $this->state(), 'used' => $this->used(), 'entries' => $now->plan->entries,
            'price' => $now->plan->price_paise === null ? null : Rupees::format($now->plan->price_paise),
        ];
    }
}
