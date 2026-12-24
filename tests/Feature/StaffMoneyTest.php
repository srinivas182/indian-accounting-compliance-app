<?php

declare(strict_types=1);

use App\Modules\Companies\Enums\Role;
use App\Modules\Expenses\Models\Expense;
use App\Modules\StaffMoney\Balance;
use App\Modules\StaffMoney\Models\Payback;
use App\Modules\StaffMoney\Models\PaybackItem;
use Tests\Office;

beforeEach(function (): void {
    $this->office = new Office;
    $this->arjun = $this->office->add('Arjun', Role::Staff);
    $this->day = now('Asia/Kolkata')->toDateString();
    $this->base = "{$this->office->url}/staff-money";
    $this->spend = fn (string $shop, int $paise, string $from = 'own', array $more = []): Expense => $this->office->expense(['payee' => $shop, 'amount_paise' => $paise, 'paid_from' => $from, ...$more], $this->arjun);
    $this->pay = fn (int $paise, string $how = 'upi') => $this->post("{$this->base}/{$this->arjun->id}/pay", ['amount_paise' => $paise, 'dated' => $this->day, 'paid_how' => $how, 'reference' => 'UPI-1']);
    $this->give = fn (int $paise, bool $returned = false) => $this->post("{$this->base}/{$this->arjun->id}/advance", ['amount_paise' => $paise, 'dated' => $this->day, 'paid_how' => 'cash', 'returned' => $returned]);
    $this->balance = fn (): array => $this->office->in(function (): array {
        $b = Balance::of($this->arjun->id);

        return [$b->owedPaise, $b->advanceLeftPaise, $b->duePaise()];
    });
    $this->actingAs($this->office->owner);
});

it('owes only approved own-money expenses', function (): void {
    ($this->spend)('A', 50_000);
    ($this->spend)('B', 60_000, 'company');
    ($this->spend)('C', 500_000); // Above the limit: waits for approval
    expect(($this->balance)())->toBe([50_000, 0, 50_000]);
});

it('pays several expenses with one payment, and never twice', function (): void {
    ($this->spend)('A', 50_000);
    ($this->spend)('B', 70_000);
    ($this->pay)(120_000)->assertSessionHasNoErrors();
    expect(($this->balance)())->toBe([0, 0, 0]);
    ($this->pay)(1)->assertSessionHasErrors(['amount_paise' => 'You owe Arjun nothing now.']);

    // It is not a second expense.
    $this->get("{$this->office->url}/expenses")->assertInertia(fn ($page) => $page->where('totalPaise', 120_000));
});

it('covers the oldest first when only a part is paid', function (): void {
    $old = ($this->spend)('Old', 50_000, 'own', ['spent_on' => now()->subDays(5)->toDateString()]);
    $new = ($this->spend)('New', 70_000);
    ($this->pay)(80_000);
    expect(($this->balance)())->toBe([40_000, 0, 40_000]);
    $this->office->in(function () use ($old, $new): void {
        expect(PaybackItem::query()->pluck('amount_paise', 'expense_id')->all())->toBe([$old->id => 50_000, $new->id => 30_000]);
    });
    ($this->pay)(40_001)->assertSessionHasErrors('amount_paise');
});

it('uses cash the person already holds', function (): void {
    ($this->give)(200_000);
    ($this->spend)('A', 50_000, 'advance');
    ($this->spend)('B', 90_000);
    expect(($this->balance)())->toBe([90_000, 150_000, -60_000]);

    ($this->pay)(0)->assertSessionHasNoErrors();
    expect(($this->balance)())->toBe([0, 60_000, -60_000]);
    ($this->give)(70_000, returned: true)->assertSessionHasErrors('amount_paise');
    ($this->give)(60_000, returned: true)->assertSessionHasNoErrors();
    expect(($this->balance)())->toBe([0, 0, 0]);
});

it('pays the extra when more was spent than the cash given', function (): void {
    ($this->give)(50_000);
    ($this->spend)('A', 80_000, 'advance');
    ($this->spend)('B', 20_000);
    expect(($this->balance)())->toBe([20_000, -30_000, 50_000]);
    ($this->pay)(50_000)->assertSessionHasNoErrors();
    expect(($this->balance)())->toBe([0, 0, 0]);
});

it('keeps a paid-back expense as it is, until the pay-back is cancelled', function (): void {
    $expense = ($this->spend)('A', 50_000);
    ($this->pay)(50_000);
    $undo = session('undo');
    $url = "{$this->office->url}/expenses/{$expense->id}";
    $form = fn (int $paise) => $this->office->form(['payee' => 'A', 'amount_paise' => $paise, 'paid_from' => 'own']);

    $this->put($url, $form(60_000))->assertSessionHasErrors('amount_paise');
    $this->post("{$url}/cancel")->assertSessionHasErrors('amount_paise');
    $this->put($url, [...$form(50_000), 'purpose' => 'a note is fine'])->assertSessionHasNoErrors();

    $this->post($undo)->assertSessionHasNoErrors();
    expect(($this->balance)())->toBe([50_000, 0, 50_000]);
    $this->put($url, $form(60_000))->assertSessionHasNoErrors();
});

it('lets people see only their own, and nobody pay themselves', function (): void {
    ($this->spend)('A', 50_000);
    $priya = $this->office->add('Priya', Role::Accountant);
    $this->office->expense(['payee' => 'P', 'paid_from' => 'own'], $priya);

    $this->actingAs($this->arjun)->get($this->base)->assertRedirect("{$this->base}/{$this->arjun->id}");
    $this->get("{$this->base}/{$this->arjun->id}")->assertInertia(fn ($page) => $page->where('duePaise', 50_000)->where('canPay', false));
    $this->get("{$this->base}/{$priya->id}")->assertNotFound();
    ($this->pay)(50_000)->assertForbidden();

    $this->actingAs($priya)->post("{$this->base}/{$priya->id}/pay", ['amount_paise' => 80_000, 'dated' => $this->day, 'paid_how' => 'upi'])->assertForbidden();
    ($this->pay)(50_000)->assertSessionHasNoErrors();
});

it('makes a slip that lists the expenses', function (): void {
    ($this->give)(10_000);
    ($this->spend)('Raju Auto', 50_000);
    ($this->pay)(40_000);
    $id = $this->office->in(fn () => Payback::query()->sole()->id);
    file_put_contents($file = (string) tempnam(sys_get_temp_dir(), 'v'), $this->get("{$this->base}/slips/{$id}")->assertOk()->getContent());
    expect(shell_exec('pdftotext -layout '.escapeshellarg($file).' -'))->toContain('Raju Auto')->toContain('₹500')->toContain('Less: cash already given')->toContain('Rupees Four Hundred Only');
    $this->actingAs($this->office->add('Kiran', Role::Staff))->get("{$this->base}/slips/{$id}")->assertNotFound();
});
