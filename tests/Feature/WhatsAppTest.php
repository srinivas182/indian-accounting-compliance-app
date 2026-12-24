<?php

declare(strict_types=1);

use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Settings\Settings;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Office;

beforeEach(function (): void {
    Storage::fake('local');
    $this->travelTo('2026-12-24 06:00:00');
    config(['services.whatsapp' => ['token' => 't', 'phone_id' => '77', 'version' => 'v24.0', 'code_template' => 'c', 'app_secret' => 's', 'verify_token' => 'v', 'number' => '+91 1']]);
    $this->office = new Office;
    $this->office->owner->update(['mobile' => '+919800000010', 'email' => null]);
    $pdf = (string) file_get_contents(base_path('tests/Fixtures/bills/city-computers.pdf'));
    Http::fake([
        'graph.facebook.com/v24.0/media1' => Http::response(['url' => 'https://lookaside.fbsbx.com/x']),
        'graph.facebook.com/v24.0/evil' => Http::response(['url' => 'https://evil.example.com/x']),
        'lookaside.fbsbx.com/*' => Http::response($pdf),
        '*' => Http::response(['ok' => true]),
    ]);
    $this->n = 0;
    $this->post = function (array $message, string $from = '919800000010', ?string $signature = null) {
        $body = json_encode(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '77'], 'messages' => [['id' => 'm'.++$this->n, 'from' => $from, ...$message]]]]]]]]);

        return $this->call('POST', '/hooks/whatsapp', server: ['HTTP_X_HUB_SIGNATURE_256' => $signature ?? 'sha256='.hash_hmac('sha256', $body, 's'), 'CONTENT_TYPE' => 'application/json'], content: $body);
    };
    /** The last answer sent to the person: [words, [title => id]] */
    $this->last = function (): array {
        $sent = collect(Http::recorded(fn (Sent $r) => str_ends_with($r->url(), '/messages') && in_array($r['type'] ?? '', ['text', 'interactive'], true)))->last();
        $m = $sent === null ? [] : $sent[0]->data();
        $choices = [...collect(data_get($m, 'interactive.action.buttons', []))->pluck('reply')->all(), ...data_get($m, 'interactive.action.sections.0.rows', [])];

        return [$m['text']['body'] ?? data_get($m, 'interactive.body.text', ''), array_column($choices, 'id', 'title')];
    };
    $this->say = function (string $text, string $from = '919800000010'): array {
        ($this->post)(['type' => 'text', 'text' => ['body' => $text]], $from)->assertOk();

        return ($this->last)();
    };
    $this->press = function (string $title, string $from = '919800000010'): array {
        ($this->post)(['type' => 'interactive', 'interactive' => ['button_reply' => ['id' => ($this->last)()[1][$title]]]], $from)->assertOk();

        return ($this->last)();
    };
    $this->only = fn (): Expense => $this->office->in(fn () => Expense::query()->with('payee', 'category', 'voucher', 'bill')->whereNull('cancelled_at')->sole());
});

it('takes messages only from Meta', function (): void {
    ($this->post)(['type' => 'text', 'text' => ['body' => 'hi']], signature: 'sha256=wrong')->assertForbidden();
    $this->get('/hooks/whatsapp?hub_verify_token=wrong&hub_challenge=1')->assertForbidden();
    $this->get('/hooks/whatsapp?hub.verify_token=v&hub.challenge=123')->assertOk()->assertSee('123');
    config(['services.whatsapp.app_secret' => null]);
    ($this->post)(['type' => 'text', 'text' => ['body' => 'hi']])->assertNotFound();
    Http::assertNothingSent();
});

it('saves a typed payment in two messages, makes the voucher, and undoes it', function (): void {
    expect(($this->say)('paid 350 to Raju for auto')[1])->toHaveKeys(['My own money', 'Company card or UPI', 'Not paid yet']);
    [$words, $choices] = ($this->press)('Company card or UPI');
    expect($words)->toContain('Saved: ₹350 to Raju')->and($choices)->toHaveKeys(['There is no bill', 'Wrong, undo'])
        ->and(($this->only)())->status->toBe(ExpenseStatus::Approved)->came_from->toBe('whatsapp')->paid_from->toBe(PaidFrom::Company);
    expect(($this->press)('There is no bill')[0])->toContain('Voucher V/26-27/0001 is made in the name of Raju');
    expect(($this->say)('wrong')[0])->toContain('Undone');
    expect($this->office->in(fn () => Expense::query()->whereNull('cancelled_at')->count()))->toBe(0);
    expect(($this->say)('undo')[0])->toBe('There is nothing to undo.');
});

it('asks only for what is missing, one thing at a time', function (): void {
    expect(($this->say)('spent 1.5k yesterday')[0])->toContain('What was it for?');
    expect(($this->say)('zzz')[0])->toContain('I do not know that one');
    expect(($this->say)('stationery')[0])->toContain('Who was paid?');
    expect(($this->say)('Gupta Stores')[0])->toContain('How was it paid?');
    expect(($this->say)('my own money')[0])->toContain('Saved: ₹1,500 to Gupta Stores, stationery');
    expect(($this->only)()->spent_on->toDateString())->toBe('2026-12-23');
});

it('reads a bill, asks how it was paid, and knows the same bill again', function (): void {
    $file = ['type' => 'document', 'document' => ['id' => 'media1', 'filename' => 'bill.pdf']];
    ($this->post)($file);
    expect(($this->last)()[0])->toContain('I read: ₹2,400, City Computers')->toContain('What was it for?');
    expect(($this->say)('printer repair')[0])->toBe("₹2,400 to City Computers, computer repair.\n\nHow was it paid?");
    expect(($this->press)('Company card or UPI')[0])->toContain('Saved: ₹2,400')->not->toContain('photo of the bill');
    expect(($this->only)()->bill_id)->not->toBeNull();
    ($this->post)($file);
    ($this->press)('Company card or UPI');
    expect(($this->last)()[0])->toContain('This file was sent before');
    ($this->press)('Yes, the same');
    ($this->only)();
    ($this->post)(['type' => 'image', 'image' => ['id' => 'evil']]);
    expect(($this->last)()[0])->toContain('did not arrive');
    Http::assertNotSent(fn (Sent $r) => str_contains($r->url(), 'evil.example.com'));
});

it('puts a photo with the payment typed just before', function (): void {
    ($this->say)('2400 to City Computers for repair');
    ($this->press)('Company card or UPI');
    ($this->post)(['type' => 'document', 'document' => ['id' => 'media1']]);
    expect(($this->last)()[0])->toContain('Is this the bill for ₹2,400');
    expect(($this->press)('Yes')[0])->toContain('Bill added');
    expect(($this->only)())->bill_id->not->toBeNull()->amount_paise->toBe(240_000);
});

it('lets the owner decide in the chat, only for the amount that was shown', function (): void {
    $arjun = $this->office->add('Arjun', Role::Staff);
    $arjun->update(['mobile' => '+919800000012', 'email' => null]);
    $this->office->in(fn () => app(Settings::class)->put('approval_limit_paise', 0));
    ($this->say)('900 to Cafe for client lunch', '919800000012');
    expect(($this->press)('My own money', '919800000012')[0])->toContain('Sent for approval');

    $asked = collect(Http::recorded(fn (Sent $r) => ($r['type'] ?? '') === 'template'))->last()[0]->data();
    $payload = data_get($asked, 'template.components.1.parameters.0.payload');
    expect($asked['to'])->toBe('919800000010')->and($payload)->toContain('|yes:');

    // Arjun cannot press the owner's button.
    ($this->post)(['type' => 'button', 'button' => ['payload' => $payload]], '919800000012');
    expect(($this->only)()->status)->toBe(ExpenseStatus::Waiting);
    $this->office->in(fn () => ($this->only)()->update(['amount_paise' => 95_000]));
    ($this->post)(['type' => 'button', 'button' => ['payload' => $payload]]);
    expect(($this->last)()[0])->toContain('This has changed since');

    ($this->say)('what waits for my approval?');
    ($this->press)('Do not approve');
    expect(($this->say)('Paid by the customer')[0])->toContain('Arjun is told why')->and(($this->only)())->status->toBe(ExpenseStatus::Rejected)->decision_note->toBe('Paid by the customer');
});

it('tells strangers nothing, and only once a day', function (): void {
    expect(($this->say)('hi', '919999999999')[0])->toContain('not connected');
    ($this->say)('hi', '919999999999');
    Http::assertSentCount(3); // Seen twice, answered once
    $this->office->in(fn () => Membership::query()->where('user_id', $this->office->owner->id)->update(['ended_at' => now()]));
    expect(($this->say)('how much is in the bank?')[0])->toContain('not connected');
});

it('asks which company when there are two, and keeps them apart', function (): void {
    $second = new Office('Second Co');
    $second->in(fn () => Membership::create(['company_id' => $second->company->id, 'user_id' => $this->office->owner->id, 'role' => Role::Staff]));
    expect(($this->say)('hi')[1])->toHaveKeys(['Sample IT', 'Second Co']);
    ($this->press)('Second Co');
    expect(($this->say)('how much is in the bank?')[0])->toContain("Second Co\n\nThat is not open to you");
    ($this->say)('350 to Raju for auto');
    ($this->press)('My own money');
    expect($second->in(fn () => Expense::query()->count()))->toBe(1)->and($this->office->in(fn () => Expense::query()->count()))->toBe(0);
    ($this->say)('change company');
    ($this->press)('Sample IT');
    expect(($this->say)('how much is in the bank?')[0])->toContain('Add a bank statement first');
});

it('answers each person only with what they may see', function (Role $role, string $question, string $answer): void {
    $this->office->expense(['payee' => 'City Computers', 'amount_paise' => 240_000]);
    $this->office->expense(['payee' => 'Power Co', 'amount_paise' => 500_000, 'category_id' => $this->office->category('electricity'), 'paid_from' => 'not_paid', 'paid_how' => null, 'due_on' => '2027-01-05']);
    $this->office->expense(['payee' => 'Asha', 'amount_paise' => 700_000, 'category_id' => $this->office->category('salaries'), 'spent_on' => '2026-12-02']);
    $person = $role === Role::Owner ? $this->office->owner : tap($this->office->add('Someone', $role))->update(['mobile' => '+919800000055']);
    expect(($this->say)($question, ltrim((string) $person->mobile, '+'))[0])->toContain($answer);
})->with([
    [Role::Owner, 'how much did we spend this month?', 'The company spent ₹14,400 this month.'],
    [Role::Owner, 'how much on electricity in december', '₹5,000 on electricity in December 2026'],
    [Role::Owner, 'How much did we pay to City Computers this year?', '₹2,400 at City Computers this year'],
    [Role::Owner, 'how much on salaries this month?', '₹7,000 on salaries'],
    [Role::Accountant, 'how much did we spend this month?', 'The company spent ₹7,400 this month.'],
    [Role::Accountant, 'what do we have to pay?', 'Power Co: ₹5,000, by 5 Jan'],
    [Role::Staff, 'how much did we spend this month?', 'You spent ₹0 this month.'],
    [Role::Staff, 'How much did we pay to City Computers this year?', 'You spent ₹0 this year'],
    [Role::Staff, 'who owes us money?', 'not open to you'],
    [Role::Staff, 'what do we have to pay?', 'not open to you'],
    [Role::Ca, '500 to Raju for auto', 'not add expenses'],
    [Role::Ca, 'who owes us money?', 'No customer owes you anything.'],
]);

it('answers on the website too, and never during a preview', function (): void {
    $url = "{$this->office->url}/ask";
    $this->actingAs($this->office->owner)->postJson($url, ['text' => 'hi'])->assertOk()->assertJsonPath('choices.0.title', 'What do we have to pay?');
    $draft = $this->postJson($url, ['text' => '350 to Raju for auto'])->json();
    $this->postJson($url, ['choice' => $draft['choices'][0]['id']])->assertOk()->assertJsonPath('choices.1.title', 'Wrong, undo');
    expect(($this->only)()->came_from)->toBe('website');
    $arjun = $this->office->add('Arjun', Role::Staff);
    $id = $this->office->in(fn () => Membership::query()->where('user_id', $arjun->id)->sole()->id);
    $this->withSession(['preview_membership' => $id])->postJson($url, ['text' => 'hi'])->assertForbidden();
});
