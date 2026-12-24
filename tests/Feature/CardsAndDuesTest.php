<?php

declare(strict_types=1);

use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\MoneyAccount;
use App\Modules\Bank\Models\Statement;
use App\Modules\Companies\Enums\Role;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Reading\RuleBillReader;
use App\Modules\Expenses\Actions\SaveExpense;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\Payee;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\Receipt;
use App\Modules\StaffMoney\Models\Advance;
use App\Support\Files\CsvDownload;
use App\Support\Messages\DeliverMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Office;

beforeEach(function (): void {
    Storage::fake('local');
    Queue::fake([DeliverMessage::class]);
    $this->travelTo('2026-12-26 12:00:00');
    $this->office = new Office('Sample IT', ['gstin' => '29AAGCB7383J1Z4', 'gst_kind' => 'regular', 'state_code' => '29', 'address' => 'Road 1']);
    $this->actingAs($this->office->owner);
    $this->bank = "{$this->office->url}/bank";
    $this->check = function (array $rows, string $account = 'Main', string $kind = 'bank'): Statement {
        $id = $this->office->in(fn () => MoneyAccount::query()->firstOrCreate(['name' => $account], ['kind' => $kind])->id);
        $text = "Date,Narration,Ref No,Debit,Credit\n";
        foreach ($rows as [$day, $words, $rupees]) {
            $text .= "{$day}/12/2026,{$words},,".($rupees < 0 ? -$rupees.',' : ','.$rupees)."\n";
        }
        $this->post("{$this->bank}/statements", ['account_id' => $id, 'file' => UploadedFile::fake()->createWithContent('s.csv', $text)])->assertSessionHasNoErrors();

        return $this->office->in(fn () => Statement::query()->where('status', 'checking')->latest('id')->firstOrFail());
    };
    $this->add = fn (Statement $s, array $data = []) => $this->post("{$this->bank}/statements/{$s->id}/add", $data);
    $this->line = fn (string $words): BankLine => $this->office->in(fn () => BankLine::query()->with('matches', 'category')->where('words', 'like', "%{$words}%")->sole());
    $this->billFrom = fn (string $account): string => $this->office->in(fn () => Document::create(['path' => 'x', 'name' => 'b.pdf', 'mime' => 'application/pdf', 'bytes' => 1, 'sha256' => hash('sha256', $account.Str::random()), 'reading' => 'done', 'facts' => app(RuleBillReader::class)->parse("Tax Invoice\nPlease pay to\nBank A/c No: {$account}\nIFSC HDFC0000001\nDue date: 10/01/2027\nTotal 5,000.00")->toArray()])->id);
});

it('joins the card payment in the bank with the card, so nothing is counted twice', function (): void {
    ($this->add)(($this->check)([['10', 'CREDIT CARD PAYMENT 4417', -9000]]));
    $this->get($this->bank)->assertInertia(fn ($page) => $page->where('cardMissing', 900_000));

    ($this->add)(($this->check)([['02', 'AMAZON WEB SERVICES', -7000], ['04', 'HOTEL LAKE VIEW', -2000], ['10', 'PAYMENT RECEIVED THANK YOU', 9000]], 'Company card', 'card'));
    expect(($this->line)('THANK YOU')->matches->sole()->subject_id)->toBe(($this->line)('CREDIT CARD PAYMENT')->id)
        ->and(($this->line)('AMAZON')->state)->toBe('open');
    $this->get($this->bank)->assertInertia(fn ($page) => $page->where('cardMissing', 0));
});

it('finds a missing card line with the total due', function (): void {
    ($this->add)(($this->check)([['02', 'SHOP A', -1000]], 'Company card', 'card'), ['closing_paise' => -100_000])->assertSessionHasNoErrors();
    $next = ($this->check)([['12', 'SHOP B', -500]], 'Company card', 'card');
    ($this->add)($next, ['closing_paise' => -200_000])->assertSessionHasErrors('closing_paise');
    ($this->add)($next, ['closing_paise' => -150_000])->assertSessionHasNoErrors();
});

it('turns cash from the bank into money a person holds', function (): void {
    $arjun = $this->office->add('Arjun', Role::Staff);
    $stranger = (new Office('Other'))->owner;
    ($this->add)(($this->check)([['03', 'ATM CASH WDL', -5000]]));
    $url = "{$this->bank}/lines/".($this->line)('ATM')->id;
    $this->post("{$url}/link", ['type' => 'Cash', 'ids' => [$stranger->id]])->assertSessionHasErrors('line');
    $this->post("{$url}/link", ['type' => 'Cash', 'ids' => [$arjun->id]])->assertSessionHasNoErrors();
    $advance = fn (): Advance => $this->office->in(fn () => Advance::query()->sole());
    expect($advance())->user_id->toBe($arjun->id)->amount_paise->toBe(500_000)->cancelled_at->toBeNull();
    $this->post("{$url}/undo");
    expect($advance()->cancelled_at)->not->toBeNull();
});

it('lists bills to pay, the late ones first, and pays one with undo', function (): void {
    $late = $this->office->expense(['payee' => 'Late Ltd', 'paid_from' => 'not_paid', 'paid_how' => null, 'due_on' => '2026-12-20']);
    $this->office->expense(['payee' => 'Soon Ltd', 'paid_from' => 'not_paid', 'paid_how' => null, 'due_on' => '2026-12-30']);
    $this->office->expense();
    $this->get("{$this->office->url}/to-pay")->assertInertia(fn ($page) => $page->has('bills', 2)->where('bills.0.payee', 'Late Ltd')->where('bills.0.lateDays', 6)->where('bills.1.dueSoon', true));
    $this->post("{$this->office->url}/to-pay/{$late->id}/paid", ['paid_how' => 'bank'])->assertSessionHas('undo');
    $this->get("{$this->office->url}/to-pay")->assertInertia(fn ($page) => $page->has('bills', 1));
    $this->post("{$this->office->url}/to-pay/{$late->id}/not-paid");
    $this->get("{$this->office->url}/to-pay")->assertInertia(fn ($page) => $page->has('bills', 2));
    $this->actingAs($this->office->add('Arjun', Role::Staff))->get("{$this->office->url}/to-pay")->assertForbidden();
});

it('warns when the bank account on a bill changes, until someone pays it', function (): void {
    $bill = fn (string $account, string $number): Expense => $this->office->in(function () use ($account, $number): Expense {
        $expense = new Expense;
        $expense->bill_id = ($this->billFrom)($account);
        $expense->added_by = $this->office->owner->id;

        return app(SaveExpense::class)->handle($expense, $this->office->form(['payee' => 'Net World', 'amount_paise' => 500_000, 'bill_number' => $number, 'paid_from' => 'not_paid', 'paid_how' => null]));
    });
    $bill('50100011112222', 'A1');
    $new = $bill('50100099998888', 'A2');
    $payee = fn (): Payee => $this->office->in(fn () => Payee::query()->where('name', 'Net World')->sole());
    expect($payee()->pay_to_last4)->toBe('2222');
    $this->get("{$this->office->url}/to-pay")->assertInertia(fn ($page) => $page->where('bills', fn ($bills) => collect($bills)->sum(fn ($b) => count($b['warnings'])) === 1 && str_contains(collect($bills)->flatMap(fn ($b) => $b['warnings'])->first(), 'ends in 8888. Before it was 2222')));
    $this->post("{$this->office->url}/to-pay/{$new->id}/paid", ['paid_how' => 'bank'])->assertSessionHasNoErrors();
    expect($payee()->pay_to_last4)->toBe('8888');
});

it('warns when a bill is much more than usual', function (): void {
    foreach ([1, 2, 3] as $n) {
        $this->office->expense(['payee' => 'Power Co', 'amount_paise' => 200_000 + $n, 'bill_number' => "P{$n}"]);
    }
    $this->office->expense(['payee' => 'Power Co', 'amount_paise' => 900_000, 'bill_number' => 'P9', 'paid_from' => 'not_paid', 'paid_how' => null]);
    $this->get("{$this->office->url}/to-pay")->assertInertia(fn ($page) => $page->where('bills.0.warnings.0', fn ($w) => str_contains($w, 'usually about ₹2,000')));
});

it('reads a salary sheet, compares it with the bank, and keeps it private', function (): void {
    $file = UploadedFile::fake()->createWithContent('dec.csv', "December salaries\nS.No,Employee Name,Gross,Net Pay\n1,Asha,\"60,000\",\"52,500.50\"\n2,Ravi,40000,38000\n,Total,100000,90500.50\n");
    ($this->add)(($this->check)([['24', 'NEFT SALARY DEC', -90500.5]]));
    $url = "{$this->office->url}/salaries";
    $this->post($url, ['month' => '2026-12', 'file' => $file])->assertSessionHasNoErrors();
    $this->get($url)->assertInertia(fn ($page) => $page->where('sheets.0.people', 2)->where('sheets.0.totalPaise', 9_050_050)->where('sheets.0.paidPaise', 9_050_050));
    $this->post($url, ['month' => '2026-12', 'file' => UploadedFile::fake()->createWithContent('x.csv', "A,B\n1,2")])->assertSessionHasErrors('file');
    $this->post($url, ['month' => '2027-02', 'file' => $file])->assertSessionHasErrors('month');

    $this->actingAs($this->office->add('Priya', Role::Accountant))->get($url)->assertForbidden();
    $this->actingAs($this->office->add('Lakshmi', Role::Ca, ['see_salaries']))->get($url)->assertOk();
    $this->post($url, ['month' => '2026-12', 'file' => $file])->assertForbidden();
});

it('keeps the certificate, charges and TDS with the payment', function (): void {
    $pay = function (array $customer, array $data): Receipt {
        $c = $this->office->in(fn () => Customer::create(['state_code' => '29', 'address' => 'x', ...$customer]));
        $this->post("{$this->office->url}/invoices", ['customer_id' => $c->id, 'dated' => '2026-12-01', 'inr_rate' => '84', 'lines' => [['description' => 'Web', 'sac' => '998314', 'quantity' => 1, 'rate' => 100_000, 'gst' => '0']]])->assertSessionHasNoErrors();
        $id = $this->office->in(fn () => Invoice::query()->latest('id')->firstOrFail()->id);
        $this->post("{$this->office->url}/invoices/{$id}/final")->assertSessionHasNoErrors();
        $this->post("{$this->office->url}/invoices/{$id}/receive", ['dated' => '2026-12-20', ...$data])->assertSessionHasNoErrors();

        return $this->office->in(fn () => Receipt::query()->latest('id')->firstOrFail());
    };
    $usd = $pay(['name' => 'Acme Inc', 'country' => 'US', 'state_code' => null, 'currency' => 'USD'], ['settles' => 100_000, 'received_paise' => 8_350_000]);
    $url = "{$this->office->url}/invoices/receipts/{$usd->id}";
    $total = $usd->exchange_paise - $usd->charges_paise;
    $this->post("{$url}/charges", ['charges_paise' => 30_000])->assertSessionHasNoErrors();
    $now = $this->office->in(fn () => Receipt::query()->findOrFail($usd->id));
    expect($now->charges_paise)->toBe(30_000)->and($now->exchange_paise - $now->charges_paise)->toBe($total);

    $this->get("{$url}/fira")->assertNotFound();
    $this->post("{$url}/fira", ['file' => new UploadedFile(base_path('tests/Fixtures/bills/city-computers.pdf'), 'fira.pdf', null, null, true)])->assertSessionHasNoErrors();
    $this->get("{$url}/fira")->assertOk();

    $inr = $pay(['name' => '=Bright'], ['received_paise' => 90_000, 'tds_paise' => 10_000]);
    $this->post("{$this->office->url}/invoices/receipts/{$inr->id}/charges", ['charges_paise' => 1])->assertSessionHasErrors('charges_paise');
    $this->get("{$this->office->url}/invoices/tds")->assertInertia(fn ($page) => $page->where('totalPaise', 10_000)->where('customers.0.name', '=Bright'));
    expect($this->get("{$this->office->url}/invoices/tds/download")->assertOk()->streamedContent())->toContain("'=Bright")->toContain('100.00');
    $this->get("{$this->office->url}/invoices/tds?year=2024")->assertInertia(fn ($page) => $page->where('totalPaise', 0));
});

it('writes cells that cannot run in Excel', function (): void {
    expect(array_map(CsvDownload::safe(...), ['=1+1', '@x', '-5', 'ok', -5]))->toBe(["'=1+1", "'@x", '-5', 'ok', '-5'])
        ->and(CsvDownload::rupees(-5))->toBe('-0.05')->and(CsvDownload::rupees(123_456))->toBe('1234.56');
});
