<?php

declare(strict_types=1);

use App\Modules\Bank\Models\MoneyAccount;
use App\Modules\Bank\Models\Statement;
use App\Modules\Bot\QuestionAgent;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Documents\Models\Document;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Questions\Models\Question;
use App\Modules\Review\SendMonthlyReview;
use App\Support\Messages\DeliverMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Office;

beforeEach(function (): void {
    Storage::fake('local');
    Queue::fake([DeliverMessage::class]);
    $this->travelTo('2026-12-05 06:00:00');
    $this->office = new Office('Sample IT', ['gstin' => '29AAGCB7383J1Z4', 'gst_kind' => 'regular', 'state_code' => '29', 'address' => 'Road 1']);
    $this->actingAs($this->office->owner);
    $this->url = $this->office->url;
    $this->spend = fn (string $payee, string $code, int $rupees, string $day, array $more = []) => $this->office->expense(['payee' => $payee, 'category_id' => $this->office->category($code), 'amount_paise' => $rupees * 100, 'spent_on' => $day, 'no_bill_reason' => 'x', ...$more]);
    $this->sell = function (string $name, int $rupees, string $day, array $customer = []): void {
        $c = $this->office->in(fn () => Customer::query()->firstOrCreate(['name' => $name], ['state_code' => '29', 'address' => 'x', ...$customer]));
        $this->post("{$this->url}/invoices", ['customer_id' => $c->id, 'dated' => $day, 'due_on' => $day, 'lines' => [['description' => 'Web', 'sac' => '998314', 'quantity' => 1, 'rate' => $rupees * 100, 'gst' => '1800']]])->assertSessionHasNoErrors();
        $this->post("{$this->url}/invoices/".$this->office->in(fn () => Invoice::query()->latest('id')->firstOrFail())->id.'/final')->assertSessionHasNoErrors();
    };
    $this->review = fn (string $month = '2026-11'): array => $this->get("{$this->url}/profit/review?month={$month}")->assertOk()->viewData('page')['props'];
    $this->points = fn (): array => array_column(($this->review)()['iq']['parts'], 'points', 'id');
});

it('gives no score without enough data, and says why', function (): void {
    $iq = ($this->review)()['iq'];
    expect($iq['score'])->toBeNull()->and($iq['parts'][0]['how'])->toBe('We need a bank statement with balances.');
});

it('scores each part by its rule and scales what is known', function (): void {
    foreach (['2026-08', '2026-09', '2026-10', '2026-11'] as $n => $m) {
        ($this->spend)('Rent Co', 'rent', 10_000, "{$m}-05");
    }
    ($this->sell)('A', 60_000, '2026-11-02');
    ($this->sell)('B', 40_000, '2026-11-03');
    $props = ($this->review)();
    expect(($this->points)())->toBe(['cash' => null, 'customers' => 8, 'spending' => 20, 'papers' => 20, 'taxes' => 20])
        ->and($props['iq']['score'])->toBe(85)->and($props['iq']['words'])->toBe('Healthy')->and($props['iq']['parts'][1]['how'])->toBe('A brings 60% of your sales.');

    // The balance at the end of November counts, not the later one: 35,000 for 10,000 a month.
    $account = $this->office->in(fn () => MoneyAccount::create(['name' => 'Main', 'kind' => 'bank']));
    $this->post("{$this->url}/bank/statements", ['account_id' => $account->id, 'file' => UploadedFile::fake()->createWithContent('s.csv', "Date,Narration,Ref No,Debit,Credit,Balance\n28/11/2026,SMS ALERT CHGS,,10,,35000\n02/12/2026,GST PMT CBIC,,34000,,1000\n")]);
    $this->post("{$this->url}/bank/statements/".$this->office->in(fn () => Statement::query()->sole())->id.'/add');
    expect(($this->points)()['cash'])->toBe(15);

    ($this->spend)('Rent Co', 'rent', 6_000, '2026-11-06', ['no_bill_reason' => null, 'bill_number' => '2']);
    expect(($this->points)())->toMatchArray(['spending' => 3, 'papers' => 13]);
});

it('compares each group with its usual month', function (): void {
    foreach (['2026-08', '2026-09', '2026-10'] as $m) {
        ($this->spend)('Rent Co', 'rent', 10_000, "{$m}-05");
        ($this->spend)('Cloud', 'hosting', 2_000, "{$m}-06");
    }
    ($this->spend)('Rent Co', 'rent', 10_500, '2026-11-05');
    ($this->spend)('Cloud', 'hosting', 9_000, '2026-11-06');
    ($this->spend)('Ads', 'advertising', 5_000, '2026-11-07');
    $props = ($this->review)();
    expect(array_column($props['spending'], 'state', 'group'))->toBe(['Office running' => 'healthy', 'Software and IT' => 'check', 'Sales and marketing' => 'new'])
        ->and($props['suggestions'][0])->title->toBe('Software and IT cost more than usual')->paise->toBe(700_000);
});

it('gives ideas from the entries, and forgets them when asked', function (): void {
    ($this->spend)('Old', 'rent', 100, '2026-06-01');
    foreach (['2026-09', '2026-10', '2026-11'] as $m) {
        ($this->spend)('Tool Inc', 'software', 1_000, "{$m}-03", ['bill_id' => $this->office->in(fn () => Document::create(['path' => $m, 'name' => 'b', 'mime' => 'application/pdf', 'bytes' => 1, 'sha256' => hash('sha256', $m), 'reading' => 'done', 'facts' => ['currency' => 'USD']]))->id]);
        ($this->spend)('Clean Hands', 'housekeeping', 500, "{$m}-04");
        ($this->spend)('Ravi', 'freelancers', 20_000, "{$m}-05");
    }
    ($this->spend)('Misc', 'other', 9_000, '2026-11-08');
    ($this->sell)('Slow Ltd', 1_000, '2026-10-01');
    ($this->sell)('Slow Ltd', 2_000, '2026-11-01');
    $ids = fn (): array => collect(($this->review)()['suggestions'])->map(fn ($s) => explode(':', $s['id'])[0])->all();
    expect($ids())->toBe(['new', 'new', 'nobill', 'nobill', 'tds', 'foreign', 'other', 'slow']);

    // A person who may not ask, and one without a CA.
    $this->post("{$this->url}/profit/review/ask-ca", ['what' => 'tds', 'month' => '2026-11'])->assertSessionHasErrors('what');
    $ca = $this->office->add('Lakshmi', Role::Ca);
    $this->post("{$this->url}/profit/review/ask-ca", ['what' => 'other:2026-11', 'month' => '2026-11'])->assertNotFound();
    $this->post("{$this->url}/profit/review/ask-ca", ['what' => 'tds', 'month' => '2026-11'])->assertSessionHasNoErrors();
    expect($this->office->in(fn () => Question::query()->sole()))->assigned_to->toBe($ca->id)->body->toContain('Do we have to cut TDS')->and($ids())->not->toContain('tds');
    $undo = $this->post("{$this->url}/profit/review/dismiss", ['what' => 'foreign'])->getSession()->get('undo');
    expect($ids())->not->toContain('foreign');
    $this->post($undo);
    expect($ids())->toContain('foreign');
});

it('is only for people who may see profit', function (): void {
    $this->actingAs($this->office->add('Priya', Role::Accountant))->get("{$this->url}/profit/review")->assertForbidden();
    $this->actingAs($this->office->add('Arjun', Role::Staff))->post("{$this->url}/profit/review/dismiss", ['what' => 'x'])->assertForbidden();
});

it('sends the review once there is a score', function (): void {
    SendMonthlyReview::dispatchSync($this->office->company->id);
    Queue::assertNothingPushed();
    foreach (['2026-08', '2026-09', '2026-10', '2026-11'] as $m) {
        ($this->spend)('Rent Co', 'rent', 10_000, "{$m}-05");
    }
    SendMonthlyReview::dispatchSync($this->office->company->id);
    Queue::assertPushed(DeliverMessage::class, fn (DeliverMessage $j) => str_contains($j->message->lines[0], 'Financial IQ 100 of 100') && $j->to === $this->office->owner->email);
    expect(app(CurrentMember::class)->isKnown())->toBeFalse();
});

it('understands free questions only when switched on, and never lets the helper answer', function (): void {
    ($this->spend)('Power Co', 'electricity', 700, '2026-11-09');
    $ask = fn (string $text): string => $this->postJson("{$this->url}/ask", ['text' => $text])->assertOk()->json('text');
    QuestionAgent::fake([['subject' => 'spent', 'period' => 'last month', 'about' => 'electricity']])->preventStrayPrompts();
    expect($ask('pichle mahine bijli ka kharcha kitna tha'))->toContain('I did not understand');
    QuestionAgent::assertNeverPrompted();

    config(['services.bot.ai' => true]);
    expect($ask('pichle mahine bijli ka kharcha kitna tha'))->toContain('₹700 on electricity last month');

    // The helper cannot open a door that is closed for this person.
    QuestionAgent::fake([['subject' => 'profit', 'period' => null, 'about' => null], ['subject' => 'drop table', 'period' => 5, 'about' => []]]);
    $this->actingAs($this->office->add('Arjun', Role::Staff));
    expect($ask('labham entha vachindi'))->toContain('not open to you')->and($ask('something odd here'))->toContain('I did not understand');
    expect($this->office->in(fn () => Membership::query()->count()))->toBe(2);
});
