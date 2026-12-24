<?php

declare(strict_types=1);

use App\Modules\Approvals\Jobs\RemindApprovals;
use App\Modules\Companies\Enums\Role;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Vouchers\Models\Voucher;
use App\Support\Company\ForEachCompany;
use App\Support\India\FiscalYear;
use App\Support\Messages\DeliverMessage;
use App\Support\Money\InWords;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Office;

beforeEach(function (): void {
    Storage::fake('local');
    Queue::fake([DeliverMessage::class]);
    $this->office = new Office;
    $this->arjun = $this->office->add('Arjun', Role::Staff);
    $this->status = fn (Expense $e): string => $this->office->in(fn () => $e->refresh()->status->value);
    $this->voucher = fn (Expense $e): ?Voucher => $this->office->in(fn () => Voucher::query()->where('expense_id', $e->id)->whereNull('ended_at')->first());
    $this->big = fn (array $more = []): Expense => $this->office->expense(['amount_paise' => 240_000, 'paid_from' => 'own', ...$more], $this->arjun);
    $this->links = fn () => Queue::pushed(DeliverMessage::class, fn (DeliverMessage $j) => $j->message->template === 'approval')->map(fn (DeliverMessage $j) => ['to' => $j->to, 'url' => $j->message->url])->values()->all();
    $this->decide = fn (Expense $e, array $data) => $this->post("{$this->office->url}/expenses/{$e->id}/decide", $data);
});

it('saves small ones, asks for large ones, and never asks an owner', function (): void {
    expect(($this->status)(($this->big)(['amount_paise' => 100_000])))->toBe('approved')
        ->and(($this->status)(($this->big)(['payee' => 'B'])))->toBe('waiting')
        ->and(($this->status)($this->office->expense(['amount_paise' => 9_000_000])))->toBe('approved')
        ->and(($this->links)())->toHaveCount(1);
});

it('lets the owner approve from the message, one time', function (): void {
    $expense = ($this->big)();
    $url = ($this->links)()[0]['url'];

    // Opening it changes nothing, also when a mail program opens it by itself.
    $this->get($url)->assertInertia(fn ($page) => $page->component('approvals/link')->where('expense.amountPaise', 240_000));
    expect(($this->status)($expense))->toBe('waiting');

    $this->post($url, ['answer' => 'yes'])->assertRedirect($url);
    expect(($this->status)($expense))->toBe('approved')->and($this->office->in(fn () => $expense->refresh()->decided_by))->toBe($this->office->owner->id);

    $this->get($url)->assertInertia(fn ($page) => $page->component('approvals/ended'));
    $this->post($url, ['answer' => 'no', 'note' => 'changed my mind']);
    expect(($this->status)($expense))->toBe('approved');
    Queue::assertPushed(DeliverMessage::class, fn (DeliverMessage $j) => $j->to === $this->arjun->email && str_starts_with($j->message->title, 'Approved'));
});

it('ends the link when the amount changes or three days pass', function (): void {
    $expense = ($this->big)();
    $this->actingAs($this->arjun)->put("{$this->office->url}/expenses/{$expense->id}", $this->office->form(['amount_paise' => 900_000, 'paid_from' => 'own']))->assertSessionHasNoErrors();
    [$old, $new] = array_column(($this->links)(), 'url');
    $this->get($old)->assertInertia(fn ($page) => $page->component('approvals/ended'));
    $this->get($new)->assertInertia(fn ($page) => $page->where('expense.amountPaise', 900_000));
    $this->travel(4)->days();
    $this->get($new)->assertInertia(fn ($page) => $page->component('approvals/ended'));
});

it('asks again when staff change an approved amount', function (): void {
    $expense = ($this->big)();
    $this->actingAs($this->office->owner);
    ($this->decide)($expense, ['answer' => 'yes']);
    $form = fn (array $more) => $this->office->form(['amount_paise' => 240_000, 'paid_from' => 'own', ...$more]);

    $this->actingAs($this->arjun)->put("{$this->office->url}/expenses/{$expense->id}", $form(['purpose' => 'only a note']));
    expect(($this->status)($expense))->toBe('approved');
    $this->put("{$this->office->url}/expenses/{$expense->id}", $form(['amount_paise' => 500_000]));
    expect(($this->status)($expense))->toBe('waiting');
});

it('rejects with a reason, and the person can send it again', function (): void {
    $expense = ($this->big)();
    $this->actingAs($this->office->owner);
    ($this->decide)($expense, ['answer' => 'no'])->assertSessionHasErrors('note');
    ($this->decide)($expense, ['answer' => 'no', 'note' => 'Not for work']);
    expect(($this->status)($expense))->toBe('rejected');

    $this->actingAs($this->arjun)->put("{$this->office->url}/expenses/{$expense->id}", $this->office->form(['amount_paise' => 240_000, 'paid_from' => 'own', 'purpose' => 'Client printer']));
    expect(($this->status)($expense))->toBe('waiting');
});

it('sends a question and gives a new link with the answer', function (): void {
    $expense = ($this->big)();
    $url = ($this->links)()[0]['url'];
    $this->post($url, ['answer' => 'ask', 'note' => 'Which printer?']);
    expect(($this->status)($expense))->toBe('waiting');
    $this->actingAs($this->arjun)->get("{$this->office->url}/expenses/{$expense->id}")->assertInertia(fn ($page) => $page->where('comments.0.body', 'Which printer?'));
    $this->post("{$this->office->url}/expenses/{$expense->id}/comments", ['body' => 'The one in reception']);
    expect(($this->links)())->toHaveCount(2);
});

it('lets nobody else decide', function (): void {
    $expense = ($this->big)();
    $this->actingAs($this->arjun);
    ($this->decide)($expense, ['answer' => 'yes'])->assertSessionHasErrors('note');
    $this->actingAs($this->office->add('Lakshmi', Role::Ca));
    ($this->decide)($expense, ['answer' => 'yes'])->assertSessionHasErrors('note');
    $this->actingAs((new Office('Other'))->owner)->post("{$this->office->url}/expenses/{$expense->id}/decide", ['answer' => 'yes'])->assertNotFound();
    expect(($this->status)($expense))->toBe('waiting');
});

it('uses the backup only after a day, within the limit, and never for their own', function (): void {
    $priya = $this->office->add('Priya', Role::Accountant, [], 300_000);
    $expense = ($this->big)();
    $large = ($this->big)(['payee' => 'Large', 'amount_paise' => 400_000]);
    $own = $this->office->expense(['payee' => 'Own', 'amount_paise' => 200_000], $priya);

    $this->actingAs($priya);
    ($this->decide)($expense, ['answer' => 'yes'])->assertSessionHasErrors('note');
    $this->travel(25)->hours();
    app(ForEachCompany::class)->run(fn (string $id) => RemindApprovals::dispatchSync($id));
    expect(collect(($this->links)())->where('to', $priya->email))->toHaveCount(1);

    foreach ([$large, $own] as $not) {
        ($this->decide)($not, ['answer' => 'yes'])->assertSessionHasErrors('note');
    }
    $this->get("{$this->office->url}/approvals")->assertInertia(fn ($page) => $page->has('waiting', 1));
    ($this->decide)($expense, ['answer' => 'yes'])->assertSessionHasNoErrors();

    // One reminder, not one every hour.
    $before = count(($this->links)());
    app(ForEachCompany::class)->run(fn (string $id) => RemindApprovals::dispatchSync($id));
    expect(($this->links)())->toHaveCount($before);
});

it('makes a voucher only after approval, with running numbers', function (): void {
    $this->travelTo('2026-12-24 12:00:00');
    $expense = ($this->big)(['no_bill_reason' => 'The shop gave no bill', 'purpose' => 'Printer', 'spent_on' => '2026-12-22']);
    expect(($this->voucher)($expense))->toBeNull();
    $this->actingAs($this->office->owner);
    ($this->decide)($expense, ['answer' => 'yes']);

    $voucher = ($this->voucher)($expense);
    expect($voucher?->number)->toBe('V/26-27/0001')->and($voucher?->shows['in_words'])->toBe('Rupees Two Thousand Four Hundred Only')->and($voucher?->shows['approved_by'])->toBe('Sunil');
    expect(($this->voucher)($this->office->expense(['payee' => 'B', 'no_bill_reason' => 'x', 'spent_on' => '2026-12-22']))?->number)->toBe('V/26-27/0002');

    $pdf = $this->get("{$this->office->url}/vouchers/{$voucher?->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    file_put_contents($file = (string) tempnam(sys_get_temp_dir(), 'v'), $pdf);
    expect(shell_exec('pdftotext -layout '.escapeshellarg($file).' -'))->toContain('Payment voucher')->toContain('₹2,400')->toContain('City Computers');
    $this->actingAs($this->office->add('Kiran', Role::Staff))->get("{$this->office->url}/vouchers/{$voucher?->id}")->assertNotFound();
});

it('lets a late bill take the place of the voucher, and keeps the voucher', function (): void {
    $expense = $this->office->expense(['no_bill_reason' => 'lost']);
    $voucher = ($this->voucher)($expense);
    $file = new UploadedFile(base_path('tests/Fixtures/bills/city-computers.pdf'), 'bill.pdf', null, null, true);
    $this->actingAs($this->office->owner)->post("{$this->office->url}/expenses/{$expense->id}/bill", ['file' => $file]);

    expect(($this->voucher)($expense))->toBeNull()->and($this->office->in(fn () => $voucher?->refresh()->ended_why))->toBe('bill_arrived');
    $this->get("{$this->office->url}/expenses")->assertInertia(fn ($page) => $page->where('totalPaise', 80_000));
});

it('ends the voucher when the expense is cancelled or changed', function (): void {
    $expense = $this->office->expense(['no_bill_reason' => 'lost']);
    $this->actingAs($this->office->owner)->put("{$this->office->url}/expenses/{$expense->id}", $this->office->form(['amount_paise' => 70_000, 'no_bill_reason' => 'lost']));
    expect(($this->voucher)($expense)?->shows['amount'])->toBe('₹700');
    $this->post("{$this->office->url}/expenses/{$expense->id}/cancel");
    expect(($this->voucher)($expense))->toBeNull()->and($this->office->in(fn () => Voucher::query()->count()))->toBe(2);
});

it('warns about large cash payments to one person in a day', function (): void {
    $this->actingAs($this->office->owner);
    $cash = fn (int $paise, string $note) => $this->office->expense(['payee' => 'Ramesh', 'amount_paise' => $paise, 'paid_how' => 'cash', 'bill_number' => $note]);
    $first = $cash(600_000, '1');
    $this->get("{$this->office->url}/expenses/{$first->id}")->assertInertia(fn ($page) => $page->where('expense.cashWarning', false));
    $cash(500_000, '2');
    $this->get("{$this->office->url}/expenses/{$first->id}")->assertInertia(fn ($page) => $page->where('expense.cashWarning', true));
});

it('gives timed work only the IDs of companies', function (): void {
    $other = new Office('Other');
    $ids = [];
    app(ForEachCompany::class)->run(function (string $id) use (&$ids): void {
        $ids[] = $id;
    });
    expect($ids)->toContain($this->office->company->id, $other->company->id);
    expect(fn () => DB::select('select * from company_list'))->toThrow(QueryException::class);
});

it('writes amounts in Indian words', function (int $paise, string $words): void {
    expect(InWords::rupees($paise))->toBe($words);
})->with([[0, 'Rupees Zero Only'], [10_503_050, 'Rupees One Lakh Five Thousand Thirty and Fifty Paise Only'], [1_234_567_800, 'Rupees One Crore Twenty Three Lakh Forty Five Thousand Six Hundred Seventy Eight Only']]);

it('knows the Indian year', function (string $day, string $year): void {
    expect(FiscalYear::of(new DateTimeImmutable($day))->name())->toBe($year);
})->with([['2026-03-31', '2025-26'], ['2026-04-01', '2026-27'], ['2100-01-01', '2099-00']]);
