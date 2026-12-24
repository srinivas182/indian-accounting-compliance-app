<?php

declare(strict_types=1);

use App\Modules\Companies\Enums\Role;
use App\Modules\Expenses\Models\Expense;
use App\Support\Messages\DeliverMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Office;

beforeEach(function (): void {
    Storage::fake('local');
    config(['services.brevo.inbound_secret' => 'a-long-secret', 'services.brevo.bills_domain' => 'bills.example.com', 'services.brevo.key' => 'k']);
    $this->office = new Office;
    $this->address = $this->office->company->billAddress();
    Http::fake([
        '*/attachments/bill' => Http::response((string) file_get_contents(base_path('tests/Fixtures/bills/city-computers.pdf'))),
        '*/attachments/logo' => Http::response('not a bill'),
    ]);
    $this->email = fn (array $more = [], string $secret = 'a-long-secret') => $this->postJson("/hooks/brevo-email/{$secret}", ['items' => [[
        'MessageId' => '<1@shop>', 'From' => ['Address' => 'shop@example.com'], 'To' => [['Address' => strtoupper((string) $this->address)]],
        'Attachments' => [['Name' => 'bill.pdf', 'DownloadToken' => 'bill'], ['Name' => 'logo.png', 'DownloadToken' => 'logo']], ...$more,
    ]]]);
    $this->drafts = fn (): array => $this->office->in(fn () => Expense::query()->get()->all());
});

it('turns an emailed bill into one draft for the owner', function (): void {
    ($this->email)()->assertOk();
    ($this->email)()->assertOk(); // Sent again by Brevo
    [$draft] = $all = ($this->drafts)();
    expect($all)->toHaveCount(1)->and($draft->status->value)->toBe('draft')->and($draft->amount_paise)->toBe(240_000)
        ->and($draft->came_from)->toBe('email')->and($draft->added_by)->toBe($this->office->owner->id);
});

it('gives a bill from a staff member to that person', function (): void {
    $arjun = $this->office->add('Arjun', Role::Staff);
    ($this->email)(['From' => ['Address' => $arjun->email]]);
    expect(($this->drafts)()[0]->added_by)->toBe($arjun->id);
});

it('tells a staff member when there was no bill', function (): void {
    $arjun = $this->office->add('Arjun', Role::Staff);
    Queue::fake([DeliverMessage::class]);
    ($this->email)(['From' => ['Address' => $arjun->email], 'Attachments' => []]);
    Queue::assertPushed(DeliverMessage::class, fn (DeliverMessage $j) => $j->to === $arjun->email);
    ($this->email)(['MessageId' => '<2>', 'From' => ['Address' => 'stranger@example.com'], 'Attachments' => []]);
    Queue::assertPushedTimes(DeliverMessage::class, 1);
});

it('ignores a wrong secret and an unknown address', function (): void {
    ($this->email)([], 'wrong')->assertNotFound();
    ($this->email)(['To' => [['Address' => 'bills-aaaaaaaaaa@bills.example.com']]])->assertOk();
    ($this->email)(['To' => [['Address' => str_replace('bills.example.com', 'evil.example.com', (string) $this->address)]]])->assertOk();
    expect(($this->drafts)())->toBe([]);
    config(['services.brevo.inbound_secret' => null]);
    ($this->email)([], '')->assertNotFound();
});
