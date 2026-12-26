<?php

declare(strict_types=1);

use App\Modules\Companies\Enums\Role;
use App\Modules\Invoices\Enums\Supply;
use App\Modules\Invoices\Jobs\RemindCustomers;
use App\Modules\Invoices\Mail\InvoiceMail;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\Receipt;
use App\Modules\Invoices\Support\ServiceCodes;
use App\Modules\Invoices\Support\TaxMaths;
use App\Modules\Settings\Settings;
use App\Support\Money\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Office;

const GST = ['gstin' => '29AAGCB7383J1Z4', 'gst_kind' => 'regular', 'state_code' => '29', 'address' => '12 Test Road, Bengaluru'];

beforeEach(function (): void {
    $this->travelTo('2026-12-24 12:00:00');
    $this->office = new Office('Sample IT', GST);
    $this->actingAs($this->office->owner);
    $this->url = fn (): string => "{$this->office->url}/invoices";
    $this->customer = fn (array $more = []): Customer => $this->office->in(fn () => Customer::create(['name' => 'Acme '.Str::random(4), 'state_code' => '29', 'address' => '1 Road', 'email' => 'acme@example.com', ...$more]));
    $this->form = fn (Customer $c, array $more = [], array $line = []): array => ['customer_id' => $c->id, 'dated' => '2026-12-20', 'due_on' => '2027-01-04', 'lines' => [['description' => 'Website development', 'sac' => '998314', 'quantity' => '1', 'rate' => 10_000_000, 'gst' => '1800', ...$line]], ...$more];
    $this->draft = function (Customer $c, array $more = [], array $line = []): Invoice {
        $this->post(($this->url)(), ($this->form)($c, $more, $line))->assertSessionHasNoErrors();

        return $this->office->in(fn () => Invoice::query()->latest('id')->firstOrFail());
    };
    $this->fresh = fn (Invoice $i): Invoice => $this->office->in(fn () => Invoice::query()->with('customer')->findOrFail($i->id));
    $this->final = function (Invoice $i): Invoice {
        $this->post(($this->url)()."/{$i->id}/final")->assertSessionHasNoErrors();

        return ($this->fresh)($i);
    };
    $this->lut = fn () => $this->office->in(function (): void {
        foreach (['lut_number' => 'AD290426001234X', 'lut_from' => '2026-04-01', 'lut_until' => '2027-03-31'] as $key => $value) {
            app(Settings::class)->put($key, $value);
        }
    });
    $this->left = fn (Invoice $i): int => $this->office->in(fn () => Invoice::query()->findOrFail($i->id)->leftToPay());
});

it('charges the right tax for each kind of customer', function (array $company, array $customer, bool $lut, Supply $supply, array $tax): void {
    $this->office->in(fn () => $this->office->company->update($company));
    $lut && ($this->lut)();
    $invoice = ($this->draft)(($this->customer)($customer), ($customer['currency'] ?? 'INR') === 'INR' ? [] : ['inr_rate' => '84.5']);
    expect($invoice->supply)->toBe($supply)->and([$invoice->cgst, $invoice->sgst, $invoice->igst])->toBe($tax)->and($invoice->total)->toBe(10_000_000 + array_sum($tax));
})->with([
    'same state' => [[], [], false, Supply::SameState, [900_000, 900_000, 0]],
    'another state' => [[], ['state_code' => '27'], false, Supply::OtherState, [0, 0, 1_800_000]],
    'abroad with a LUT' => [[], ['country' => 'US', 'state_code' => null, 'currency' => 'USD'], true, Supply::ExportLut, [0, 0, 0]],
    'abroad without a LUT' => [[], ['country' => 'US', 'state_code' => null, 'currency' => 'USD'], false, Supply::ExportTax, [0, 0, 1_800_000]],
    'SEZ in the same state, with a LUT' => [[], ['is_sez' => true, 'gstin' => '29AAGCB7383J1Z4'], true, Supply::SezLut, [0, 0, 0]],
    'SEZ without a LUT' => [[], ['is_sez' => true], false, Supply::SezTax, [0, 0, 1_800_000]],
    'composition' => [['gst_kind' => 'composition'], [], false, Supply::BillOfSupply, [0, 0, 0]],
    'no GST number' => [['gst_kind' => 'none', 'gstin' => null], [], false, Supply::Plain, [0, 0, 0]],
]);

it('looks at the LUT on the day of the invoice', function (): void {
    ($this->lut)();
    $abroad = ($this->customer)(['country' => 'US', 'state_code' => null, 'currency' => 'USD']);
    expect(($this->draft)($abroad, ['dated' => '2026-03-31', 'inr_rate' => '84'])->supply)->toBe(Supply::ExportTax)
        ->and(($this->draft)($abroad, ['dated' => '2026-04-01', 'inr_rate' => '84'])->supply)->toBe(Supply::ExportLut);
});

it('works out each line in whole paise', function (int $qty, int $rate, int $gst, array $want): void {
    expect(array_values(TaxMaths::line(Supply::SameState, $qty, $rate, $gst)))->toBe($want);
})->with([
    'half goes up' => [1_000, 25, 1_800, [25, 2, 2, 0]],
    'parts of an hour' => [1_500, 333_33, 1_800, [50_000, 4_500, 4_500, 0]],
    'large' => [1_000, 99_999_999_999, 1_800, [99_999_999_999, 9_000_000_000, 9_000_000_000, 0]],
]);

it('shares money exactly', fn (int $a, int $t, int $o, int $want) => expect(Money::share($a, $t, $o))->toBe($want))
    ->with([[100, 1, 3, 33], [200, 1, 3, 67], [1, 1, 2, 1], [-1, 1, 2, -1], [0, 5, 7, 0]]);

it('gives running numbers, and never the same twice', function (): void {
    $c = ($this->customer)();
    [$a, $b, $d] = [($this->draft)($c), ($this->draft)($c), ($this->draft)($c)];
    expect($a->number)->toBeNull();
    $this->delete(($this->url)()."/{$b->id}");
    expect(($this->final)($a)->number)->toBe('INV/26-27/0001')->and(($this->final)($a)->number)->toBe('INV/26-27/0001')->and(($this->final)($d)->number)->toBe('INV/26-27/0002');
});

it('continues old numbers when a company starts mid-year', function (): void {
    $this->office->in(fn () => app(Settings::class)->put('invoice_first_number', 42));
    $c = ($this->customer)();
    expect(($this->final)(($this->draft)($c))->number)->toBe('INV/26-27/0042')->and(($this->final)(($this->draft)($c))->number)->toBe('INV/26-27/0043');
});

it('keeps number and date in the same order', function (): void {
    $c = ($this->customer)();
    ($this->final)(($this->draft)($c, ['dated' => '2026-12-22']));
    $older = ($this->draft)($c, ['dated' => '2026-12-21']);
    $this->post(($this->url)()."/{$older->id}/final")->assertSessionHasErrors(['invoice' => 'Your last one is dated 22 December 2026. Use that date or a later one, so the numbers stay in order.']);
});

it('stops an invoice with something missing', function (array $company, array $customer, array $line, string $words): void {
    $this->office->in(fn () => $this->office->company->update($company));
    $draft = ($this->draft)(($this->customer)($customer), [], $line);
    $this->post(($this->url)()."/{$draft->id}/final")->assertSessionHasErrors('invoice');
    expect(session('errors')->first('invoice'))->toContain($words);
})->with([
    [['address' => null], [], [], 'your company address'],
    [[], ['address' => null], [], 'Add the address of Acme'],
    [[], [], ['sac' => null], 'service code'],
    [[], [], ['rate' => 0], 'an amount'],
    [['gst_kind' => 'composition'], ['state_code' => '27'], [], 'outside your state'],
    [[], ['is_sez' => true], [], 'GST number of Acme'],
]);

it('stops business invoices when e-invoicing is compulsory', function (): void {
    $this->office->in(fn () => app(Settings::class)->put('turnover_above_5cr', true));
    $business = ($this->draft)(($this->customer)(['gstin' => '29AAGCB7383J1Z4']));
    $this->post(($this->url)()."/{$business->id}/final")->assertSessionHasErrors('invoice');
    expect(($this->final)(($this->draft)(($this->customer)()))->number)->not->toBeNull();
});

it('never changes a final invoice, also not in the database', function (): void {
    $c = ($this->customer)();
    $invoice = ($this->final)(($this->draft)($c));
    $this->put(($this->url)()."/{$invoice->id}", ($this->form)($c, [], ['rate' => 1]))->assertForbidden();
    $this->delete(($this->url)()."/{$invoice->id}")->assertForbidden();

    foreach (["update invoices set total = 1, net = 1, cgst = 0, sgst = 0 where id = '{$invoice->id}'", "delete from invoices where id = '{$invoice->id}'", "update invoice_lines set rate = 1 where invoice_id = '{$invoice->id}'"] as $sql) {
        expect(fn () => $this->office->in(fn () => DB::transaction(fn () => DB::statement($sql))))->toThrow(QueryException::class, 'final invoice cannot be');
    }
});

it('keeps an old invoice as it was when names change later', function (): void {
    $c = ($this->customer)();
    $invoice = ($this->final)(($this->draft)($c));
    $this->office->in(fn () => $c->update(['name' => 'New Name']));
    $this->get(($this->url)()."/{$invoice->id}")->assertInertia(fn ($page) => $page->where('paper.buyer.name', $c->getOriginal('name') === 'New Name' ? fn ($n) => str_starts_with($n, 'Acme') : $c->name));
});

it('prints everything the rules ask for', function (): void {
    ($this->lut)();
    $read = function (Invoice $i): string {
        file_put_contents($file = (string) tempnam(sys_get_temp_dir(), 'v'), $this->get(($this->url)()."/{$i->id}/pdf")->assertOk()->getContent());

        return (string) preg_replace('/\s+/', ' ', (string) shell_exec('pdftotext -layout '.escapeshellarg($file).' -'));
    };
    $indian = $read(($this->final)(($this->draft)(($this->customer)(['state_code' => '27', 'gstin' => '27AAPFU0939F1ZV']))));
    foreach (['Tax invoice', 'INV/26-27/0001', '20 December 2026', '29AAGCB7383J1Z4', '27AAPFU0939F1ZV', 'Maharashtra (27)', '998314', '18%', 'IGST', '₹18,000', '₹1,18,000', 'Rupees One Lakh Eighteen Thousand Only'] as $words) {
        expect($indian)->toContain($words);
    }

    $export = $read(($this->final)(($this->draft)(($this->customer)(['name' => 'Bright Inc', 'country' => 'US', 'state_code' => null, 'currency' => 'USD']), ['inr_rate' => '84.5'], ['rate' => 245_050])));
    foreach (['Export invoice', '$2,450.50', 'Outside India', 'United States', 'AD290426001234X', 'LETTER OF UNDERTAKING WITHOUT PAYMENT OF INTEGRATED TAX', '₹2,07,067.25', 'USD Two Thousand Four Hundred Fifty and 50/100 only'] as $words) {
        expect($export)->toContain($words);
    }
});

it('sends the invoice, and the link shows only that one', function (): void {
    Mail::fake();
    $invoice = ($this->final)(($this->draft)(($this->customer)()));
    $this->post(($this->url)()."/{$invoice->id}/send", ['email' => 'new@example.com'])->assertSessionHasNoErrors();
    Mail::assertSent(InvoiceMail::class, fn (InvoiceMail $m) => $m->hasTo('new@example.com') && count($m->attachments()) === 1);
    expect(($this->fresh)($invoice)->sent_at)->not->toBeNull();

    $this->post('/sign-out');
    $public = route('invoice.public', ['companyId' => $this->office->company->id, 'token' => ($this->fresh)($invoice)->public_token]);
    $this->get($public)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(substr($public, 0, -1).(str_ends_with($public, 'x') ? 'y' : 'x'))->assertNotFound();
});

it('settles with TDS and part payments', function (): void {
    $invoice = ($this->final)(($this->draft)(($this->customer)()));
    $pay = fn (array $data) => $this->post(($this->url)()."/{$invoice->id}/receive", ['dated' => '2026-12-24', ...$data]);
    $pay(['received_paise' => 5_000_000])->assertSessionHasNoErrors();
    expect(($this->left)($invoice))->toBe(6_800_000);
    $pay(['received_paise' => 7_000_000])->assertSessionHasErrors('received_paise');
    $pay(['received_paise' => 5_800_000, 'tds_paise' => 1_000_000])->assertSessionHasNoErrors();
    expect(($this->left)($invoice))->toBe(0);
    $this->post(session('undo'));
    expect(($this->left)($invoice))->toBe(6_800_000);
});

it('splits a dollar payment into charges and exchange', function (): void {
    ($this->lut)();
    $invoice = ($this->final)(($this->draft)(($this->customer)(['country' => 'US', 'state_code' => null, 'currency' => 'USD']), ['inr_rate' => '84'], ['rate' => 100_000]));
    $this->post(($this->url)()."/{$invoice->id}/receive", ['dated' => '2026-12-24', 'settles' => 100_000, 'received_paise' => 8_350_000, 'charges_paise' => 30_000])->assertSessionHasNoErrors();
    $receipt = $this->office->in(fn () => Receipt::query()->sole());
    // $1,000 at ₹84 is ₹84,000. ₹83,500 came and ₹300 went to the bank, so ₹200 was lost on the rate.
    expect($receipt->exchange_paise)->toBe(-20_000)->and(($this->left)($invoice))->toBe(0);
});

it('corrects with a credit note, never more than the invoice', function (): void {
    $invoice = ($this->final)(($this->draft)(($this->customer)()));
    $this->post(($this->url)()."/{$invoice->id}/note", ['kind' => 'credit_note', 'reason' => ''])->assertSessionHasErrors('reason');
    $this->post(($this->url)()."/{$invoice->id}/note", ['kind' => 'credit_note', 'reason' => 'Less work']);
    $note = $this->office->in(fn () => Invoice::query()->where('kind', 'credit_note')->sole());
    $form = fn (int $rate) => ['dated' => '2026-12-24', 'reason' => 'Less work', 'lines' => [['description' => 'Less', 'sac' => '998314', 'quantity' => '1', 'rate' => $rate, 'gst' => '1800']]];
    $this->put(($this->url)()."/{$note->id}", $form(11_000_000));
    $this->post(($this->url)()."/{$note->id}/final")->assertSessionHasErrors('invoice');
    $this->put(($this->url)()."/{$note->id}", $form(2_000_000));
    expect(($this->final)($note)->number)->toBe('CN/26-27/0001')->and(($this->left)($invoice))->toBe(11_800_000 - 2_360_000);
});

it('reminds only when switched on, sent and unpaid, once a day', function (): void {
    Mail::fake();
    $invoice = ($this->final)(($this->draft)(($this->customer)(), ['due_on' => '2026-12-21']));
    $this->office->in(fn () => $invoice->update(['sent_at' => now()]));
    $run = fn () => RemindCustomers::dispatchSync($this->office->company->id);
    $run();
    Mail::assertNothingSent();
    $this->office->in(fn () => app(Settings::class)->put('invoice_reminders', true));
    $run();
    $run();
    Mail::assertSent(InvoiceMail::class, 1);
});

it('keeps invoices from staff, and lets the CA only look', function (): void {
    $invoice = ($this->draft)(($this->customer)());
    $this->actingAs($this->office->add('Arjun', Role::Staff))->get(($this->url)())->assertForbidden();
    $this->actingAs($this->office->add('Lakshmi', Role::Ca))->get(($this->url)()."/{$invoice->id}")->assertOk();
    $this->post(($this->url)()."/{$invoice->id}/final")->assertForbidden();
    $other = new Office('Other');
    $this->actingAs($other->owner)->get("{$other->url}/invoices/{$invoice->id}")->assertNotFound();
});

it('opens the form with and without a customer', function (): void {
    $c = ($this->customer)();
    foreach (['' => '', '?customer=abc' => '', "?customer={$c->id}" => $c->id] as $query => $id) {
        $this->get(($this->url)()."/new{$query}")->assertInertia(fn ($page) => $page->where('invoice.customerId', $id));
    }
});

it('suggests a service code', fn (string $words, ?string $code) => expect(ServiceCodes::suggest($words))->toBe($code))
    ->with([['Mobile app development, phase 2', '998314'], ['Monthly maintenance retainer', '998313'], ['Server hosting', '998315'], ['Zzz', null]]);
