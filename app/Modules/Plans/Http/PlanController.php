<?php

declare(strict_types=1);

namespace App\Modules\Plans\Http;

use App\Modules\Plans\Models\Plan;
use App\Modules\Plans\Models\PlanPayment;
use App\Modules\Plans\PlanState;
use App\Modules\Plans\Razorpay;
use App\Support\Money\Rupees;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as Answer;
use Throwable;

final readonly class PlanController
{
    public function __construct(private PlanState $state, private Razorpay $razorpay) {}

    public function show(Request $request): Response
    {
        return Inertia::render('plans/index', [
            'now' => $this->state->view(),
            'canPay' => $this->razorpay->isReady(),
            'support' => config('plans.support_email'),
            'justPaid' => $request->query('razorpay_payment_link_status') === 'paid',
            'plans' => Plan::query()->orderBy('position')->get()->map(fn (Plan $p): array => [
                'code' => $p->code, 'name' => $p->name, 'forWhom' => $p->for_whom, 'entries' => $p->entries, 'price' => $p->price_paise === null ? null : Rupees::format($p->price_paise), 'isFree' => $p->price_paise === 0,
                'month' => ($month = PlanState::price($p, 1)) === null ? null : Rupees::format($month), 'year' => ($year = PlanState::price($p, 12)) === null ? null : Rupees::format($year),
            ])->all(),
            'payments' => PlanPayment::query()->where('state', 'paid')->latest('paid_at')->limit(24)->get()->map(fn (PlanPayment $p): array => ['id' => $p->id, 'on' => $p->paid_at?->timezone('Asia/Kolkata')->format('j M Y'), 'amount' => Rupees::format($p->amount_paise), 'months' => $p->months, 'reference' => $p->reference])->all(),
        ]);
    }

    /** Opens the payment page of Razorpay. The plan changes only when Razorpay tells our server that the money came. */
    public function pay(Request $request, string $company): Answer|RedirectResponse
    {
        $data = $request->validate(['plan' => ['required', Rule::exists(Plan::class, 'code')], 'months' => ['required', Rule::in([1, 12])]]);
        $plan = Plan::query()->whereKey($data['plan'])->sole();
        $amount = PlanState::price($plan, (int) $data['months']);

        if (! $this->razorpay->isReady() || $amount === null || $amount === 0) {
            throw ValidationException::withMessages(['plan' => 'This plan cannot be paid here yet. Write to us.']);
        }

        $payment = PlanPayment::create(['plan_code' => $plan->code, 'months' => (int) $data['months'], 'amount_paise' => $amount]);

        try {
            return Inertia::location($this->razorpay->link($payment, config('app.name')." {$plan->name}, {$payment->months} ".($payment->months === 1 ? 'month' : 'months'), route('plan', $company)));
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['plan' => 'The payment page did not open. Nothing was paid. Try again in a few minutes.']);
        }
    }
}
