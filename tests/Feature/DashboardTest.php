<?php

declare(strict_types=1);

use App\Modules\Bank\Actions\LinkLine;
use App\Modules\Bank\Enums\Means;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\MoneyAccount;
use App\Modules\Bank\Models\Statement;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Dashboard\Profit;
use App\Modules\Documents\Models\Document;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Settings\Settings;
use App\Support\Messages\DeliverMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Tests\Office;

beforeEach(function (): void {
    Queue::fake([DeliverMessage::class]);
    $this->travelTo('2026-12-24 06:00:00');
    $this->office = new Office('Sample IT', ['gstin' => '29AAGCB7383J1Z4', 'gst_kind' => 'regular', 'state_code' => '29', 'address' => 'Road 1']);
    $this->actingAs($this->office->owner);
    $this->line = function (string $day, int $paise, Means $means, ?string $code = null, string $state = 'done'): BankLine {
        return $this->office->in(function () use ($day, $paise, $means, $code, $state): BankLine {
            $account = MoneyAccount::query()->firstOrCreate(['name' => 'Main'], ['kind' => 'bank']);
            $document = Document::query()->firstOrCreate(['name' => 's.csv'], ['path' => 'x', 'mime' => 'text/csv', 'bytes' => 1, 'sha256' => str_repeat('a', 64)]);
            $statement = Statement::query()->firstOrCreate(['account_id' => $account->id], ['document_id' => $document->id, 'added_by' => $this->office->owner->id, 'status' => 'added', 'from_day' => '2026-12-01', 'to_day' => '2026-12-20', 'closing_paise' => 5_000_000]);

            return BankLine::create(['account_id' => $account->id, 'statement_id' => $statement->id, 'dated' => $day, 'position' => 1, 'words' => 'X', 'amount_paise' => $paise, 'fingerprint' => Str::random(64), 'state' => $state, 'means' => $means, 'category_id' => $code === null ? null : $this->office->category($code)]);
        });
    };
    $this->invoice = function (int $rate, string $dated = '2026-12-05', array $customer = [], ?string $due = null): Invoice {
        $c = $this->office->in(fn () => Customer::query()->firstOrCreate(['name' => $customer['name'] ?? 'Bright Retail'], ['state_code' => '29', 'address' => 'x', ...$customer]));
        $this->post("{$this->office->url}/invoices", ['customer_id' => $c->id, 'dated' => $dated, 'due_on' => $due, 'inr_rate' => '80', 'lines' => [['description' => 'Web', 'sac' => '998314', 'quantity' => 1, 'rate' => $rate, 'gst' => '1800']]])->assertSessionHasNoErrors();
        $i = $this->office->in(fn () => Invoice::query()->latest('id')->firstOrFail());
        $this->post("{$this->office->url}/invoices/{$i->id}/final")->assertSessionHasNoErrors();

        return $i;
    };
    $this->result = fn (string $from = '2026-12-01', string $to = '2026-12-31', string $path = '/profit?period=2026-12'): array => $this->get($this->office->url.$path)->assertOk()->viewData('page')['props'];
    $this->risks = fn (): array => array_column($this->get($this->office->url)->assertOk()->viewData('page')['props']['risks'], null, 'id');
});

it('counts income and costs once, without GST, loans, transfers or tax', function (): void {
    ($this->invoice)(10_000_000); // 1,00,000 and GST on top
    $bill = $this->office->in(fn () => Document::create(['name' => 'b.pdf', 'path' => 'b', 'mime' => 'application/pdf', 'bytes' => 1, 'sha256' => str_repeat('b', 64), 'reading' => 'done']));
    $with = $this->office->expense(['amount_paise' => 118_000, 'gst_paise' => 18_000]);
    $this->office->in(fn () => $with->update(['bill_id' => $bill->id])); // GST can be claimed: 1,000
    $this->office->expense(['payee' => 'Cafe', 'amount_paise' => 105_000, 'gst_paise' => 5_000, 'category_id' => $this->office->category('staff_meals')]); // Not on food: 1,050
    $this->office->expense(['payee' => 'Later Ltd', 'amount_paise' => 50_000, 'paid_from' => 'not_paid', 'paid_how' => null]); // A bill to pay is a cost: 500
    ($this->line)('2026-12-10', -4_000_000, Means::Cost, 'salaries'); // 40,000
    ($this->line)('2026-12-11', 20_000, Means::Interest); // 200 income
    ($this->line)('2026-12-12', 10_000, Means::Refund, 'staff_meals'); // 100 less for food
    ($this->line)('2026-12-12', -900_000, Means::Loan, 'loan');
    ($this->line)('2026-12-12', -900_000, Means::Transfer, 'own_transfer');
    ($this->line)('2026-12-12', -900_000, Means::Tax, 'gst');
    ($this->line)('2026-12-13', -70_000, Means::Cost, 'taxi', 'open'); // Waits for an answer
    // The bank line of an expense is not a second cost.
    $matched = ($this->line)('2026-12-14', -105_000, Means::Cost, 'staff_meals', 'open');
    $this->office->in(fn () => app(LinkLine::class)->handle($matched, 'Expense', [Expense::query()->where('amount_paise', 105_000)->sole()->id]));

    $props = ($this->result)();
    expect($props['result']['income'])->toBe(10_020_000)->and($props['result']['cost'])->toBe(100_000 + 105_000 + 50_000 + 4_000_000 - 10_000)
        ->and($props['result']['profit'])->toBe($props['result']['income'] - $props['result']['cost'])->and($props['unexplained'])->toBe(['out' => 70_000, 'in' => 0, 'count' => 1]);

    // Every number is exactly the sum of the entries behind it.
    foreach ([...$props['result']['incomeRows'], ...$props['result']['costRows']] as $row) {
        $why = ($this->result)(path: "/profit?period=2026-12&why={$row['key']}")['why'];
        expect($why['paise'])->toBe($row['paise'])->and(array_sum(array_column($why['entries'], 'paise')))->toBe($row['paise']);
    }

    $this->get("{$this->office->url}/profit/download?period=2026-12")->assertOk();
});

it('spreads equipment over three years, to the last paisa', function (): void {
    $this->office->expense(['payee' => 'Laptop World', 'amount_paise' => 10_000_001, 'spent_on' => '2026-10-15', 'category_id' => $this->office->category('computers')]);
    $sum = fn (string $from, string $to): int => $this->office->in(function () use ($from, $to): int {
        app(CurrentMember::class)->set(Membership::query()->where('user_id', $this->office->owner->id)->sole());

        return app(Profit::class)->of(CarbonImmutable::parse($from), CarbonImmutable::parse($to))['cost'];
    });
    expect($sum('2026-10-01', '2026-10-31'))->toBe(277_778)->and($sum('2026-09-01', '2026-09-30'))->toBe(0)
        ->and($sum('2026-10-01', '2029-09-30'))->toBe(10_000_001)->and($sum('2029-10-01', '2030-12-31'))->toBe(0);
});

it('counts a dollar invoice at its rate, then the difference and the charges', function (): void {
    $i = ($this->invoice)(100_000, customer: ['name' => 'Acme Inc', 'country' => 'US', 'state_code' => null, 'currency' => 'USD', 'address' => 'x']);
    $total = $this->office->in(fn () => Invoice::query()->findOrFail($i->id)->total);
    $this->post("{$this->office->url}/invoices/{$i->id}/receive", ['dated' => '2026-12-20', 'settles' => $total, 'received_paise' => intdiv($total * 82, 1) - 5_000, 'charges_paise' => 5_000])->assertSessionHasNoErrors();
    $rows = array_column([...($p = ($this->result)()['result'])['incomeRows'], ...$p['costRows']], 'paise', 'key');
    expect($rows['invoiced'])->toBe(8_000_000)->and($rows['exchange'])->toBe($total * 2)->and($rows['charges'])->toBe(5_000);
});

it('shows profit only to those who may see it, and keeps salaries apart', function (): void {
    ($this->line)('2026-12-10', -4_000_000, Means::Cost, 'salaries');
    $salaries = $this->office->category('salaries');
    $this->actingAs($this->office->add('Arjun', Role::Staff))->get("{$this->office->url}/profit")->assertForbidden();
    $this->get($this->office->url)->assertInertia(fn ($page) => $page->where('profit', null)->where('risks', [])->where('toGet', null)->has('mine'));
    $this->actingAs($this->office->add('Priya', Role::Accountant))->get("{$this->office->url}/profit")->assertForbidden();
    $this->get($this->office->url)->assertInertia(fn ($page) => $page->where('profit', null)->has('toGet')->where('risks', fn ($r) => collect($r)->whereIn('id', ['cash_left', 'one_customer'])->isEmpty()));
    $this->actingAs($this->office->add('Lakshmi', Role::Ca))->get("{$this->office->url}/profit?period=2026-12")
        ->assertInertia(fn ($page) => $page->where('result.cost', 4_000_000)->where('result.costRows', [['key' => 'private', 'name' => 'Other costs', 'paise' => 4_000_000]]));
    $this->get("{$this->office->url}/profit?period=2026-12&why={$salaries}")->assertForbidden();
});

it('puts the most serious risk first and says nothing when all is well', function (): void {
    ($this->line)('2026-12-10', -1_000, Means::Tax, 'gst'); // There is a statement, so no hint to add one
    expect(($this->risks)())->toBe([]);

    ($this->invoice)(10_000_000, '2026-10-01', due: '2026-10-16');
    $this->office->expense(['payee' => 'Late Ltd', 'paid_from' => 'not_paid', 'paid_how' => null, 'due_on' => '2026-12-20', 'amount_paise' => 80_000]);
    ($this->line)('2026-12-13', -70_000, Means::Cost, 'taxi', 'open');
    $this->office->expense(['payee' => 'Rent Co', 'amount_paise' => 60_000_000, 'spent_on' => '2026-10-05', 'category_id' => $this->office->category('rent')]);
    $this->office->in(fn () => app(Settings::class)->put('approval_limit_paise', 0));
    $this->office->expense(['payee' => 'Cafe', 'amount_paise' => 30_000], $this->office->add('Arjun', Role::Staff));

    $risks = ($this->risks)();
    expect(array_keys($risks))->toBe(['late_customers', 'cash_left', 'late_bills', 'bank_lines', 'approvals'])
        ->and($risks['late_customers'])->level->toBe('high')->paise->toBe(11_800_000)->title->toBe('Bright Retail is late')->detail->toContain('69 days')
        ->and($risks['cash_left']['detail'])->toContain('₹2,00,000 a month');
});

it('warns about exports, one big customer and an old statement', function (): void {
    ($this->line)('2026-12-10', -1_000, Means::Tax, 'gst');
    ($this->invoice)(9_000_000);
    ($this->invoice)(500_000, customer: ['name' => 'B']);
    ($this->invoice)(500_000, customer: ['name' => 'C']);
    expect(($this->risks)()['one_customer'])->title->toBe('90% of your sales come from one customer')->level->toBe('high');
    $this->office->in(fn () => Customer::create(['name' => 'Acme', 'country' => 'US', 'currency' => 'USD', 'address' => 'x']));
    expect(($this->risks)()['lut']['title'])->toBe('No LUT saved');
    $this->office->in(fn () => app(Settings::class)->put('lut_until', '2027-01-10'));
    expect(($this->risks)()['lut']['title'])->toBe('Your LUT ends in 17 days');
    $this->travelTo('2027-02-01 06:00:00');
    expect(($this->risks)())->toHaveKey('old_statement')->and(($this->risks)()['lut']['title'])->toBe('Your LUT has expired');
});

it('reads the home page with a fixed number of queries', function (): void {
    foreach (range(1, 3) as $n) {
        ($this->invoice)(1_000_000 * $n);
        $this->office->expense(['payee' => "P{$n}", 'amount_paise' => 1_000 * $n]);
    }
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($this->office->url)->assertOk();

        return count(DB::getQueryLog());
    };
    $few = $count();
    foreach (range(4, 12) as $n) {
        ($this->invoice)(1_000_000 * $n);
        $this->office->expense(['payee' => "P{$n}", 'amount_paise' => 1_000 * $n]);
    }
    expect($count())->toBeLessThanOrEqual($few + 2);
});
