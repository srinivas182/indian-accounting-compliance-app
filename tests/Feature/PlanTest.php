<?php

declare(strict_types=1);

use App\Modules\Companies\Enums\Role;
use App\Modules\Expenses\Models\Expense;
use App\Modules\History\Models\HistoryEntry;
use App\Modules\Plans\Models\Plan;
use App\Modules\Plans\Models\PlanPayment;
use App\Modules\Plans\PlanState;
use App\Support\Messages\DeliverMessage;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Office;

beforeEach(function (): void {
    Queue::fake([DeliverMessage::class]);
    $this->travelTo('2026-12-24 06:00:00');
    config(['plans.enforced' => true, 'plans.razorpay' => ['key' => 'k', 'secret' => 's', 'webhook_secret' => 'w']]);
    $this->office = new Office;
    $this->actingAs($this->office->owner);
    $this->url = $this->office->url;
    $this->until = fn (): ?string => $this->office->in(fn () => app(PlanState::class)->current()->until?->toDateString());
    $this->hook = function (PlanPayment $p, array $change = [], string $secret = 'w', string $event = 'payment_link.paid') {
        $body = json_encode(['event' => $event, 'payload' => ['payment' => ['entity' => ['id' => 'pay_1']], 'payment_link' => ['entity' => ['id' => 'plink_1', 'reference_id' => $p->id, 'amount_paid' => $p->amount_paise, 'currency' => 'INR', 'notes' => ['company' => $p->company_id], ...$change]]]]);

        return $this->call('POST', '/hooks/razorpay', server: ['HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, $secret), 'CONTENT_TYPE' => 'application/json'], content: $body);
    };
});

it('starts with a trial, warns, and then only reads. Data is never locked away', function (): void {
    expect(($this->until)())->toBe('2027-01-23');
    $expense = $this->office->expense();
    $this->travelTo('2027-02-01 06:00:00'); // In the extra days
    $this->get($this->url)->assertInertia(fn ($page) => $page->where('shell.planNote', fn ($n) => str_contains($n, 'Everything still works')));
    $this->post("{$this->url}/expenses", $this->office->form(['payee' => 'A']))->assertSessionHasNoErrors();

    $this->travelTo('2027-02-10 06:00:00');
    $this->post("{$this->url}/expenses", $this->office->form(['payee' => 'B']))->assertSessionHasErrors('plan');
    $this->post("{$this->url}/expenses/{$expense->id}/cancel")->assertSessionHasErrors('plan');
    $this->get("{$this->url}/expenses/{$expense->id}")->assertOk();
    $this->post("{$this->url}/close/packs", ['all' => true])->assertSessionHasNoErrors();
    $ask = fn (array $in): string => $this->postJson("{$this->url}/ask", $in)->assertOk()->json('text');
    expect($ask(['text' => 'how much did we spend last month?']))->toContain('₹0')->and($ask(['text' => '350 to Raju for auto']))->toContain('Your plan ended')->and($ask(['choice' => "undo:{$expense->id}"]))->toContain('Your plan ended')
        ->and($this->office->in(fn () => Expense::query()->count()))->toBe(2);

    config(['plans.enforced' => false]); // As in the MCS trial
    $this->post("{$this->url}/expenses", $this->office->form(['payee' => 'B']))->assertSessionHasNoErrors();
});

it('pays with Razorpay, and only their signed message counts, once', function (): void {
    Http::fake(['api.razorpay.com/*' => Http::response(['id' => 'plink_1', 'short_url' => 'https://rzp.io/i/x'])]);
    $pay = fn (string $plan) => $this->post("{$this->url}/plan/pay", ['plan' => $plan, 'months' => 12]);
    $pay('starter')->assertSessionHasErrors('plan'); // No price yet
    $pay('free')->assertSessionHasErrors('plan');
    Plan::query()->whereKey('starter')->update(['price_paise' => 50_000]);
    $pay('starter')->assertRedirect('https://rzp.io/i/x');
    Http::assertSent(fn (Sent $r) => $r['amount'] === 708_000 && $r['notes']['company'] === $this->office->company->id); // 500 for 12 months and 18% GST
    $payment = $this->office->in(fn () => PlanPayment::query()->sole());
    $before = ($this->until)();

    ($this->hook)($payment, secret: 'wrong')->assertForbidden();
    ($this->hook)($payment, ['amount_paid' => 100])->assertOk();
    ($this->hook)($payment, ['id' => 'plink_other'])->assertOk();
    ($this->hook)($payment, event: 'payment_link.expired')->assertOk();
    expect(($this->until)())->toBe($before)->toBe('2027-01-23');

    ($this->hook)($payment)->assertOk();
    ($this->hook)($payment)->assertOk(); // Sent again
    expect(($this->until)())->toBe('2028-01-23');
    $this->get("{$this->url}/plan")->assertInertia(fn ($page) => $page->where('now.code', 'starter')->where('now.isTrial', false)->has('payments', 1));
    config(['plans.razorpay.webhook_secret' => null]);
    ($this->hook)($payment)->assertNotFound();
});

it('opens HQ only for our team, and shows counts but no money', function (): void {
    $this->office->expense(['payee' => 'Secret Shop', 'amount_paise' => 1_234_500]);
    $other = new Office('Other Ltd');
    $this->get('/hq')->assertNotFound();
    $this->post("/hq/companies/{$other->company->id}/plan", ['plan' => 'free'])->assertNotFound();
    $this->get('/hq/queues')->assertForbidden();

    config(['plans.hq' => [$this->office->owner->email]]);
    $page = $this->get('/hq')->assertOk();
    $page->assertInertia(fn ($p) => $p->has('companies', 2)->where('companies', fn ($c) => collect($c)->firstWhere('name', 'Sample IT')['entries'] === 1));
    expect($page->getContent())->not->toContain('Secret Shop')->not->toContain('1234500')->not->toContain('12,345');

    // It still cannot open the company of someone else.
    $this->get($other->url)->assertNotFound();
    $this->post("/hq/companies/{$other->company->id}/plan", ['plan' => 'business', 'until' => null])->assertSessionHasNoErrors();
    $this->post("/hq/companies/{$this->office->company->id}/payment", ['plan' => 'starter', 'months' => 3, 'amount_paise' => 177_000, 'reference' => 'NEFT 1'])->assertSessionHasNoErrors();
    $this->post('/hq/plans/starter', ['price_paise' => 49_900, 'entries' => null])->assertSessionHasNoErrors();
    expect($other->in(fn () => app(PlanState::class)->current()->until))->toBeNull()->and(($this->until)())->toBe('2027-04-23')->and(Plan::query()->find('starter')->price_paise)->toBe(49_900)
        ->and($other->in(fn () => HistoryEntry::query()->where('action', 'plan.changed')->sole()->user_id))->toBe($this->office->owner->id);
});

it('keeps plans from everyone but the owner', function (): void {
    $this->actingAs($this->office->add('Priya', Role::Accountant))->get("{$this->url}/plan")->assertForbidden();
});

it('lets one owner have several companies', function (): void {
    $this->get('/start')->assertOk();
    $this->post('/start', ['name' => 'Second Co', 'state_code' => '29'])->assertSessionHasNoErrors();
    $this->get('/home')->assertInertia(fn ($page) => $page->has('companies', 2));
});
