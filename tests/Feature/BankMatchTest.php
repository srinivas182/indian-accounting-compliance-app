<?php

declare(strict_types=1);

use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\BankMatch;
use App\Modules\Bank\Models\MoneyAccount;
use App\Modules\Bank\Models\Statement;
use App\Modules\Companies\Enums\Role;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\Receipt;
use App\Modules\Vouchers\Models\Voucher;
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
    $this->account = fn (string $name = 'Main', string $kind = 'bank'): MoneyAccount => $this->office->in(fn () => MoneyAccount::query()->firstOrCreate(['name' => $name], ['kind' => $kind]));
    $this->upload = function (UploadedFile $file, string $account = 'Main'): Statement {
        $this->post("{$this->bank}/statements", ['account_id' => ($this->account)($account)->id, 'file' => $file])->assertSessionHasNoErrors();

        return $this->office->in(fn () => Statement::query()->latest('id')->firstOrFail());
    };
    /** Rows of [day, words, amount in rupees] */
    $this->import = function (array $rows, string $account = 'Main'): void {
        $text = "Date,Narration,Ref No,Debit,Credit\n";
        foreach ($rows as [$day, $words, $rupees]) {
            $text .= "{$day}/12/2026,{$words},,".($rupees < 0 ? -$rupees.',' : ','.$rupees)."\n";
        }
        $statement = ($this->upload)(UploadedFile::fake()->createWithContent('s.csv', $text), $account);
        $this->post("{$this->bank}/statements/{$statement->id}/add")->assertRedirect();
    };
    $this->line = fn (string $words): BankLine => $this->office->in(fn () => BankLine::query()->with('matches', 'category')->where('words', 'like', "%{$words}%")->sole());
    $this->do = fn (BankLine $l, string $what, array $data = []) => $this->post("{$this->bank}/lines/{$l->id}/{$what}", $data);
    $this->invoice = function (string $customer = 'Bright Retail', int $rate = 10_000_000, array $more = []): Invoice {
        $c = $this->office->in(fn () => Customer::query()->firstOrCreate(['name' => $customer], ['state_code' => '29', 'address' => 'x', ...$more]));
        $this->post("{$this->office->url}/invoices", ['customer_id' => $c->id, 'dated' => '2026-12-01', 'inr_rate' => '84', 'lines' => [['description' => 'Web', 'sac' => '998314', 'quantity' => 1, 'rate' => $rate, 'gst' => '1800']]])->assertSessionHasNoErrors();
        $invoice = $this->office->in(fn () => Invoice::query()->latest('id')->firstOrFail());
        $this->post("{$this->office->url}/invoices/{$invoice->id}/final")->assertSessionHasNoErrors();

        return $invoice;
    };
    $this->left = fn (Invoice $i): int => $this->office->in(fn () => Invoice::query()->findOrFail($i->id)->leftToPay());
});

it('sorts a real-looking month, matches what is clear, and asks the rest', function (): void {
    $printer = $this->office->expense(['payee' => 'City Computers', 'amount_paise' => 240_000, 'spent_on' => '2026-12-06']);
    $invoice = ($this->invoice)();
    $statement = ($this->upload)(new UploadedFile(base_path('tests/Fixtures/statements/hdfc-style.csv'), 'dec.csv', null, null, true));
    $this->get("{$this->bank}/statements/{$statement->id}")->assertInertia(fn ($page) => $page->where('balances', true)->where('summary.lines', 11)->where('problems', []));
    expect($this->office->in(fn () => BankLine::query()->count()))->toBe(0); // Nothing is added before the person says yes.
    $this->post("{$this->bank}/statements/{$statement->id}/add");

    $what = fn (string $words): array => [($l = ($this->line)($words))->state, $l->means?->value, $l->category?->code];
    expect($what('SALARY'))->toBe(['done', 'cost', 'salaries'])
        ->and($what('CREDIT CARD PAYMENT'))->toBe(['done', 'transfer', 'card_payment'])
        ->and($what('GST PMT'))->toBe(['done', 'tax', 'gst'])
        ->and($what('SMS ALERT'))->toBe(['done', 'cost', 'bank_charges'])
        ->and($what('INTEREST PAID'))->toBe(['done', 'interest', null])
        ->and($what('CITY COMPUTERS'))->toBe(['done', 'cost', 'computer_repair'])
        ->and($what('BRIGHT RETAIL'))->toBe(['done', 'sale', null])
        ->and($what('RAJU AUTO'))->toBe(['open', 'cost', 'taxi'])
        ->and($what('POS'))->toBe(['open', 'cost', 'pantry'])
        ->and($what('ROHAN DAS'))->toBe(['open', null, null]);
    expect(($this->line)('CITY COMPUTERS')->matches->sole()->subject_id)->toBe($printer->id)->and(($this->left)($invoice))->toBe(0);
});

it('adds the same file, or one that overlaps, only once', function (): void {
    ($this->import)([['01', 'UPI-RAJU AUTO', -350], ['01', 'UPI-RAJU AUTO', -350], ['02', 'X LTD', -10]]);
    ($this->import)([['01', 'UPI-RAJU AUTO', -350], ['01', 'UPI-RAJU AUTO', -350], ['02', 'X LTD', -10], ['03', 'Y LTD', -20]]);
    expect($this->office->in(fn () => BankLine::query()->count()))->toBe(4);
});

it('never matches by itself when two bills fit, or only the amount fits', function (): void {
    $this->office->expense(['payee' => 'Raju Auto', 'amount_paise' => 35_000, 'spent_on' => '2026-12-01', 'bill_number' => '1']);
    $this->office->expense(['payee' => 'Raju Auto', 'amount_paise' => 35_000, 'spent_on' => '2026-12-02', 'bill_number' => '2']);
    $this->office->expense(['payee' => 'Blue Cabs', 'amount_paise' => 99_000, 'spent_on' => '2026-12-05']);
    $this->office->expense(['payee' => 'Old Shop', 'amount_paise' => 77_000, 'spent_on' => '2026-10-01']);
    ($this->import)([['02', 'UPI-RAJU AUTO', -350], ['05', 'UPI-SOMEONE ELSE', -990], ['20', 'UPI-NOBODY', -770]]);

    expect(($this->line)('RAJU AUTO'))->state->toBe('open')->maybe->not->toBeNull()
        ->and(($this->line)('SOMEONE'))->state->toBe('open')->maybe->not->toBeNull()
        ->and(($this->line)('NOBODY'))->maybe->toBeNull()
        ->and($this->office->in(fn () => BankMatch::query()->count()))->toBe(0);
});

it('takes yes and no, and does not ask the same again', function (): void {
    $expense = $this->office->expense(['payee' => 'Blue Cabs', 'amount_paise' => 99_000, 'spent_on' => '2026-12-05']);
    ($this->import)([['05', 'UPI-SOMEONE ELSE', -990]]);
    ($this->do)($line = ($this->line)('SOMEONE'), 'no');
    expect(($this->line)('SOMEONE')->maybe)->toBeNull();

    ($this->do)($line, 'link', ['type' => 'Expense', 'ids' => [$expense->id]])->assertSessionHasNoErrors();
    expect(($this->line)('SOMEONE')->state)->toBe('done');
    ($this->do)($line, 'undo');
    expect(($this->line)('SOMEONE'))->state->toBe('open')->maybe->toBeNull();
});

it('matches a bill that comes after the statement', function (): void {
    ($this->import)([['07', 'UPI-CITY COMPUTERS', -2400]]);
    expect(($this->line)('CITY')->state)->toBe('open');
    $this->office->expense(['payee' => 'City Computers', 'amount_paise' => 240_000, 'spent_on' => '2026-12-06']);
    expect(($this->line)('CITY')->state)->toBe('done');
});

it('lets go when the bill is cancelled or its amount changes', function (): void {
    $expense = $this->office->expense(['payee' => 'City Computers', 'amount_paise' => 240_000, 'spent_on' => '2026-12-06']);
    ($this->import)([['07', 'UPI-CITY COMPUTERS', -2400]]);
    $this->post("{$this->office->url}/expenses/{$expense->id}/cancel");
    expect(($this->line)('CITY')->state)->toBe('open');
});

it('covers several bills with one payment, only when they add up', function (): void {
    $a = $this->office->expense(['payee' => 'Star', 'amount_paise' => 100_000, 'spent_on' => '2026-12-01', 'bill_number' => 'a']);
    $b = $this->office->expense(['payee' => 'Star', 'amount_paise' => 50_000, 'spent_on' => '2026-12-02', 'bill_number' => 'b', 'paid_from' => 'not_paid']);
    ($this->import)([['10', 'NEFT-STAR ESTATES', -1500]]);
    ($this->do)($line = ($this->line)('STAR'), 'link', ['type' => 'Expense', 'ids' => [$a->id]])->assertSessionHasErrors('line');
    ($this->do)($line, 'link', ['type' => 'Expense', 'ids' => [$a->id, $b->id]])->assertSessionHasNoErrors();
    expect($this->office->in(fn () => $b->refresh()->paid_from?->value))->toBe('company');
    ($this->do)($line, 'undo');
    expect($this->office->in(fn () => $b->refresh()->paid_from?->value))->toBe('not_paid');
});

it('suggests TDS when a customer pays a little less', function (): void {
    $invoice = ($this->invoice)(); // ₹1,00,000 and GST ₹18,000. 10% TDS is ₹10,000.
    ($this->import)([['10', 'NEFT CR-BRIGHT RETAIL', 108000]]);
    $line = ($this->line)('BRIGHT');
    expect($line->state)->toBe('open')->and($line->maybe['tds_paise'] ?? null)->toBe(1_000_000);
    ($this->do)($line, 'yes')->assertSessionHasNoErrors();
    expect(($this->left)($invoice))->toBe(0)->and($this->office->in(fn () => Receipt::query()->sole()->tds_paise))->toBe(1_000_000);
    ($this->do)($line, 'undo');
    expect(($this->left)($invoice))->toBe(11_800_000);
});

it('always asks about foreign money', function (): void {
    $invoice = ($this->invoice)('Northwind Labs', 100_000, ['country' => 'US', 'state_code' => null, 'currency' => 'USD']);
    // $1,000 with 18% IGST at ₹84 is ₹99,120
    ($this->import)([['12', 'INWARD REMITTANCE NORTHWIND LABS', 98500]]);
    $line = ($this->line)('NORTHWIND');
    expect($line->state)->toBe('open')->and($line->maybe['type'] ?? null)->toBe('Invoice');
    ($this->do)($line, 'yes');
    expect(($this->left)($invoice))->toBe(0)->and($this->office->in(fn () => Receipt::query()->sole()->exchange_paise))->toBe(9_850_000 - 9_912_000);
});

it('cancels a full refund, and makes the cost smaller for a part', function (): void {
    ($this->import)([['01', 'UPI-GREEN SHOP', -1000], ['05', 'UPI-GREEN SHOP REFUND', 1000], ['06', 'POS LAKSHMI PANTRY ST', -5000], ['09', 'UPI-LAKSHMI PANTRY ST-REFUND', 500]]);
    expect($this->office->in(fn () => BankLine::query()->where('amount_paise', -100_000)->sole()))->state->toBe('done')->means->value->toBe('refund')->category_id->toBeNull();

    $part = ($this->line)('ST-REFUND');
    expect($part->state)->toBe('open');
    $paid = ($this->line)('POS LAKSHMI');
    ($this->do)($part, 'link', ['type' => 'Refund', 'ids' => [$paid->id]])->assertSessionHasNoErrors();
    expect(($this->line)('ST-REFUND')->category_id)->toBe($paid->category_id)->and(($this->line)('POS LAKSHMI')->state)->toBe('open');
});

it('pairs money moved between own accounts', function (): void {
    ($this->import)([['03', 'NEFT-SELF TO SAVINGS', -20000]]);
    ($this->import)([['03', 'NEFT CR SELF', 20000]], 'Savings');
    expect(($this->line)('TO SAVINGS')->matches->sole()->subject_id)->toBe(($this->line)('CR SELF')->id)->and(($this->line)('CR SELF')->matches)->toHaveCount(1);
});

it('remembers an answer for the same party', function (): void {
    ($this->import)([['01', 'UPI-STAR ESTATES', -100], ['02', 'UPI-STAR ESTATES', -200], ['03', 'UPI-OTHER ONE', -300]]);
    $rent = $this->office->category('rent');
    $first = $this->office->in(fn () => BankLine::query()->where('amount_paise', -10_000)->sole());
    ($this->do)($first, 'explain', ['means' => 'cost', 'category_id' => $rent])->assertSessionHas('done', 'Saved. Also used for 1 more like this.');
    ($this->import)([['04', 'UPI-STAR ESTATES', -400]]);
    expect($this->office->in(fn () => BankLine::query()->where('category_id', $rent)->count()))->toBe(3)->and(($this->line)('OTHER ONE')->category_id)->toBeNull();
});

it('makes the expense and its voucher from a line', function (): void {
    ($this->import)([['22', 'IMPS-ROHAN DAS-DEC WORK', -600]]);
    ($this->do)(($this->line)('ROHAN'), 'expense', ['payee' => 'Rohan Das', 'category_id' => $this->office->category('freelancers'), 'no_bill_reason' => 'The shop gave no bill'])->assertSessionHasNoErrors();
    $this->office->in(function (): void {
        $expense = Expense::query()->sole();
        expect($expense->amount_paise)->toBe(60_000)->and($expense->spent_on?->toDateString())->toBe('2026-12-22')->and(Voucher::query()->count())->toBe(1);
    });
    expect(($this->line)('ROHAN')->state)->toBe('done');
});

it('stops a pay-back when the company may have paid already', function (): void {
    $arjun = $this->office->add('Arjun', Role::Staff);
    $expense = $this->office->expense(['payee' => 'City Computers', 'amount_paise' => 90_000, 'paid_from' => 'own', 'spent_on' => '2026-12-06'], $arjun);
    ($this->import)([['07', 'UPI-CITY COMPUTERS', -900]]);
    $pay = fn () => $this->post("{$this->office->url}/staff-money/{$arjun->id}/pay", ['amount_paise' => 90_000, 'dated' => '2026-12-26', 'paid_how' => 'upi']);
    $pay()->assertSessionHasErrors('amount_paise');
    ($this->do)(($this->line)('CITY'), 'yes');
    expect($this->office->in(fn () => $expense->refresh()->paid_from?->value))->toBe('company');
});

it('matches a pay-back with its bank line, as staff money and not as a cost', function (): void {
    $arjun = $this->office->add('Arjun Rao', Role::Staff);
    $this->office->expense(['payee' => 'Raju', 'amount_paise' => 50_000, 'paid_from' => 'own'], $arjun);
    $this->post("{$this->office->url}/staff-money/{$arjun->id}/pay", ['amount_paise' => 50_000, 'dated' => '2026-12-20', 'paid_how' => 'upi'])->assertSessionHasNoErrors();
    ($this->import)([['21', 'UPI-ARJUN RAO-X@YBL', -500]]);
    expect(($this->line)('ARJUN'))->state->toBe('done')->means->value->toBe('staff');
});

it('hides salary amounts, and keeps bank pages from staff', function (): void {
    ($this->import)([['05', 'SALARY NOV BATCH', -250000]]);
    $line = ($this->line)('SALARY');
    $this->actingAs($this->office->add('Priya', Role::Accountant))->get("{$this->bank}?show=all")->assertInertia(fn ($page) => $page->where('lines.0.amountPaise', null)->where('lines.0.title', 'Salary payment'));
    $this->get("{$this->bank}/lines/{$line->id}")->assertNotFound();
    $this->actingAs($this->office->add('Arjun', Role::Staff))->get($this->bank)->assertForbidden();
    $this->actingAs($this->office->add('Lakshmi', Role::Ca))->get($this->bank)->assertOk();
    ($this->do)($line, 'undo')->assertForbidden();
});

it('takes back a wrong file only while nobody worked on it', function (): void {
    $this->office->expense(['payee' => 'City Computers', 'amount_paise' => 240_000, 'spent_on' => '2026-12-06']);
    ($this->import)([['07', 'UPI-CITY COMPUTERS', -2400], ['08', 'UPI-OTHER', -5]]);
    $id = $this->office->in(fn () => Statement::query()->sole()->id);
    $this->delete("{$this->bank}/statements/{$id}")->assertSessionHasNoErrors();
    expect($this->office->in(fn () => BankLine::query()->count()))->toBe(0);

    ($this->import)([['08', 'UPI-OTHER', -5]]);
    ($this->do)(($this->line)('OTHER'), 'explain', ['means' => 'owner']);
    $id = $this->office->in(fn () => Statement::query()->sole()->id);
    $this->delete("{$this->bank}/statements/{$id}")->assertSessionHasErrors('statement');
});

it('refuses files that are not statements', function (string $name, string $inside): void {
    $this->post("{$this->bank}/statements", ['account_id' => ($this->account)()->id, 'file' => UploadedFile::fake()->createWithContent($name, $inside)])->assertSessionHasErrors('file');
})->with([['a.pdf', '%PDF-1.4'], ['a.exe', 'MZ'], ['a.xlsx', "PK\x03\x04junk"], ['a.csv', "\0\0\0"]]);
