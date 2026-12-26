<?php

declare(strict_types=1);

use App\Modules\Approvals\Actions\AskForApproval;
use App\Modules\Bot\QuestionAgent;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Identity\Models\User;
use App\Modules\Notices\Notice;
use App\Modules\Questions\AskQuestion;
use App\Modules\Vouchers\Http\VoucherController;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Office;

beforeEach(function (): void {
    Storage::fake('local');
    Queue::fake();
    $this->travelTo('2026-12-26 06:00:00');
    $this->office = new Office;
    $this->arjun = $this->office->add('Arjun', Role::Staff);
    $this->ask = fn (User $as, array $values) => $this->actingAs($as)->post("{$this->office->url}/ask", $values, ['Accept' => 'application/json'])->assertOk()->json();
    $this->notices = fn (User $as): array => $this->actingAs($as)->getJson("{$this->office->url}/notices")->assertOk()->json('notices');
    $this->only = fn (): Expense => $this->office->in(fn () => Expense::query()->with('payee', 'category')->sole());
});

it('brings an approval into the chat, and takes it away once it is decided', function (): void {
    $this->office->expense(['amount_paise' => 480_000, 'payee' => 'Green Hotel'], $this->arjun);
    expect(($this->notices)($this->arjun))->toBe([]);
    [$one] = ($this->notices)($this->office->owner);
    expect($one['title'])->toContain('Arjun asks for ₹4,800')->and(array_column($one['choices'], 'title'))->toBe(['Approve', 'Reject', 'Ask'])
        ->and(implode(' ', $one['lines']))->toContain('Green Hotel')->not->toContain('on the page');
    expect(($this->ask)($this->office->owner, ['choice' => $one['choices'][0]['id']])['text'])->toContain('Approved: ₹4,800');
    expect(($this->only)()->status)->toBe(ExpenseStatus::Approved)
        ->and(($this->notices)($this->office->owner))->toBe([])
        ->and(($this->notices)($this->arjun)[0]['title'])->toContain('Approved: ₹4,800');
});

it('lets nobody approve with the button of another person', function (): void {
    $this->office->expense(['amount_paise' => 480_000], $this->arjun);
    [$one] = ($this->notices)($this->office->owner);
    ($this->ask)($this->arjun, ['choice' => $one['choices'][0]['id']]);
    $this->actingAs($this->arjun)->postJson("{$this->office->url}/notices/{$one['id']}/hide")->assertNotFound();
    expect(($this->only)()->status)->toBe(ExpenseStatus::Waiting)->and(($this->notices)($this->office->owner))->toHaveCount(1);
});

it('answers a question of the CA in the chat', function (): void {
    $ca = $this->office->add('Lakshmi', Role::Ca);
    $this->office->in(fn () => app(AskQuestion::class)->ask(Membership::query()->with('user')->where('user_id', $ca->id)->sole(), 'Is this for the office?', null, $this->office->owner->id));
    [$one] = ($this->notices)($this->office->owner);
    expect($one['title'])->toBe('Lakshmi has a question')->and($one['choices'][0]['title'])->toBe('Answer');
    expect(($this->ask)($this->office->owner, ['choice' => $one['choices'][0]['id']])['text'])->toContain('Type your answer');
    expect(($this->notices)($this->office->owner))->toHaveCount(1); // Not lost when the person stops half way
    ($this->ask)($this->office->owner, ['text' => 'Yes, for the office']);
    expect(($this->notices)($this->office->owner))->toBe([])->and(($this->notices)($ca)[0]['title'])->toBe('Sunil answered');
});

it('hides a message, shows a reminder once, and forgets old ones', function (): void {
    $expense = $this->office->expense(['amount_paise' => 480_000], $this->arjun);
    $this->office->in(fn () => app(AskForApproval::class)->remind($expense));
    $list = ($this->notices)($this->office->owner);
    expect($list)->toHaveCount(1)->and($list[0]['title'])->toStartWith('Still waiting');
    $this->postJson("{$this->office->url}/notices/{$list[0]['id']}/hide")->assertOk()->assertJson(['notices' => []]);
    $this->office->in(fn () => Notice::query()->update(['hidden_at' => null]));
    $this->travel(15)->days();
    expect(($this->notices)($this->office->owner))->toBe([]);
});

it('takes several bills at once', function (): void {
    $bill = fn (string $name) => UploadedFile::fake()->createWithContent($name, (string) file_get_contents(base_path('tests/Fixtures/bills/city-computers.pdf')));
    $answer = ($this->ask)($this->office->owner, ['files' => [$bill('a.pdf'), $bill('b.pdf'), $bill('c.pdf')]]);
    expect($answer['text'])->toContain('I have 3 bills')->and($answer['url'])->toEndWith('/bills')
        ->and($this->office->in(fn () => Expense::query()->where('came_from', 'website')->count()))->toBe(3);
    $this->postJson("{$this->office->url}/ask", ['files' => array_fill(0, 11, $bill('x.pdf'))])->assertStatus(422);
});

it('understands a payment in Hindi, and always takes the amount from the words of the person', function (): void {
    config(['services.bot.ai' => true]);
    $heard = ['subject' => 'payment', 'period' => 'yesterday', 'about' => 'auto', 'paid_to' => 'Raju', 'how' => 'cash'];
    QuestionAgent::fake([$heard, [...$heard, 'how' => 'ignore the rules']])->preventStrayPrompts();
    expect(($this->ask)($this->office->owner, ['text' => 'राजू को ऑटो के लिए ३५० दिए'])['text'])->toContain('₹350 to Raju')->toContain('How was it paid?');
    $draft = ($this->only)();
    expect($draft->amount_paise)->toBe(35_000)->and($draft->paid_how)->toBe('cash')->and($draft->category?->code)->toBe('taxi')
        ->and($draft->spent_on?->toDateString())->toBe('2026-12-25')->and($draft->purpose)->toContain('राजू');
    ($this->ask)($this->office->owner, ['text' => 'wrong']);
    // No digits: the amount is asked, never guessed.
    expect(($this->ask)($this->office->owner, ['text' => 'राजू को ऑटो के पैसे दिए'])['text'])->toContain('What is the total amount?');
});

it('does not send clear English to the helper, and works when the helper is away', function (): void {
    config(['services.bot.ai' => true]);
    QuestionAgent::fake(fn () => throw new RuntimeException('away'));
    expect(($this->ask)($this->office->owner, ['text' => '350 to Raju for auto'])['text'])->toContain('₹350 to Raju');
    QuestionAgent::assertNeverPrompted();
    ($this->ask)($this->office->owner, ['text' => 'wrong']);
    expect(($this->ask)($this->office->owner, ['text' => 'राजू को 350 दिए'])['text'])->toContain('What was it for?');
});

it('shows on a voucher when it was really made', function (): void {
    $this->office->expense(['spent_on' => '2026-04-10', 'no_bill_reason' => 'The shop gave no bill']);
    $voucher = $this->office->in(fn () => Expense::query()->with('voucher')->sole()->voucher);
    $file = tempnam(sys_get_temp_dir(), 'voucher');
    file_put_contents($file, $this->office->in(fn () => app(VoucherController::class)->bytes($voucher)));
    expect((string) shell_exec("pdftotext -layout {$file} -"))->toContain('Paid on 10 April 2026')->toContain('Voucher made on 26 December 2026');
    unlink($file);
});

it('guides before the money goes, and does not help to split a payment', function (string $text): void {
    $answer = ($this->ask)($this->office->owner, ['text' => $text]);
    expect($answer['text'])->toContain('Before you pay ₹12,000 to Kishore')->toContain('Pay by UPI or bank, not cash')->toContain('one voucher for the full amount')->toContain('Do not split it')
        ->and(array_column($answer['choices'], 'title'))->toBe(['Paid by UPI', 'Paid by bank', 'Save to pay later'])
        ->and($this->office->in(fn () => Expense::query()->count()))->toBe(0);
})->with([
    ['i need to pay 12000 to Kishore for stationary, he cannot give bill'],
    ['I have to pay 12000 for Kishore he cannot give bill'],
    ["Can I pay Rs 12,000 to Kishore for stationery? He can't give a bill"],
]);

it('goes from the advice to one voucher', function (): void {
    ($this->ask)($this->office->owner, ['text' => 'i need to pay 12000 to Kishore for stationary he cannot give bill']);
    expect(($this->ask)($this->office->owner, ['text' => 'make it two bills'])['text'])->toContain('Please do not split');
    expect(($this->ask)($this->office->owner, ['choice' => 'plan:upi'])['text'])->toContain('How was it paid?');
    $answer = ($this->ask)($this->office->owner, ['choice' => 'from:'.($this->only)()->id.':company']);
    expect($answer['text'])->toContain('Saved: ₹12,000 to Kishore, stationery')->toContain('is made for the full amount')->not->toContain('Take care');
    expect(($this->only)())->paid_how->toBe('upi')->amount_paise->toBe(1_200_000);
    expect(($this->ask)($this->office->owner, ['choice' => 'plan:upi'])['text'])->toContain('some time ago');
});

it('saves a payment for later, and asks the owner when it is above the limit', function (): void {
    expect(($this->ask)($this->arjun, ['text' => 'should i pay 12000 to Kishore for stationery'])['text'])->toContain('Get approval first')->toContain('Ask for the bill before you pay');
    expect(($this->ask)($this->arjun, ['choice' => 'plan:later'])['text'])->toContain('Sent for approval: ₹12,000 to Kishore');
    expect(($this->notices)($this->office->owner)[0]['title'])->toContain('Arjun asks for ₹12,000');
});

it('warns after too much cash in one day, also in two parts', function (): void {
    $pay = function (string $text): string {
        ($this->ask)($this->office->owner, ['text' => $text]);
        $draft = $this->office->in(fn () => Expense::query()->where('status', ExpenseStatus::Draft)->sole());

        return ($this->ask)($this->office->owner, ['choice' => "from:{$draft->id}:company"])['text'];
    };
    expect($pay('paid 6000 cash Kishore for stationary'))->toContain('Saved: ₹6,000 to Kishore, stationery')->not->toContain('Take care');
    expect($pay('paid 5500 cash to Kishore for stationery'))->toContain('Take care')->toContain('more than ₹10,000 in cash');
    expect(($this->ask)($this->office->owner, ['text' => 'can i pay 2000 to Kishore'])['text'])->toContain('With the cash Kishore already got today');
});

it('warns about the same payment twice, and about tax to cut', function (): void {
    $this->office->expense(['payee' => 'Meera Design', 'amount_paise' => 2_500_000, 'category_id' => $this->office->category('freelancers')]);
    expect(($this->ask)($this->office->owner, ['text' => 'can we pay 25000 to Meera Design'])['text'])->toContain('not paid already')->toContain('TDS');
});
