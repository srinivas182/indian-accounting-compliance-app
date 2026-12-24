<?php

declare(strict_types=1);

use App\Modules\Companies\Enums\Role;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\Payee;
use App\Modules\Expenses\Support\CategoryGuesser;
use App\Modules\Expenses\Support\TypedExpense;
use Tests\Office;

beforeEach(function (): void {
    $this->office = new Office;
    $this->actingAs($this->office->owner);
});

it('reads one typed line', function (string $line, ?int $paise, ?string $payee, ?string $how, ?string $code): void {
    $this->office->in(function () use ($line, $paise, $payee, $how, $code): void {
        $typed = TypedExpense::read($line, app(CategoryGuesser::class));
        $found = $typed->categoryId === null ? null : Category::query()->findOrFail($typed->categoryId)->code;
        expect([$typed->amountPaise, $typed->payee, $typed->paidHow, $found])->toBe([$paise, $payee, $how, $code]);
    });
})->with([
    ['5000 paid to Lakshmi Pantry', 500_000, 'Lakshmi Pantry', null, 'pantry'],
    ['paid 350 for auto', 35_000, null, null, 'taxi'],
    ['₹1,250.50 to Raju Tea Stall by upi', 125_050, 'Raju Tea Stall', 'upi', 'tea'],
    ['5k for pantry cash', 500_000, null, 'cash', 'pantry'],
    ['1.5 lakh to Star Laptops for laptop', 15_000_000, 'Star Laptops', null, 'computers'],
    ['Rs. 2400 to City Computers for printer repair', 240_000, 'City Computers', null, 'computer_repair'],
    ['3000 at Hotel Residency for client lunch', 300_000, 'Hotel Residency', null, 'customer_meals'],
    ['hello', null, null, null, null],
]);

it('saves an expense and remembers the shop', function (): void {
    $this->post("{$this->office->url}/expenses", $this->office->form(['payee' => 'M/s. Lakshmi  Pantry', 'category_id' => $this->office->category('pantry')]))->assertSessionHasNoErrors();

    $this->office->in(function (): void {
        $expense = Expense::query()->sole();
        expect($expense->status->value)->toBe('approved')->and($expense->added_by)->toBe($this->office->owner->id);
        expect(Payee::named('lakshmi pantry')->id)->toBe($expense->payee_id);
        // Next time only the name is needed.
        expect(TypedExpense::read('900 to lakshmi pantry', app(CategoryGuesser::class)))->categoryId->toBe($expense->category_id)->payee->toBe('M/s. Lakshmi Pantry');
    });
});

it('asks for what is missing, in plain words', function (): void {
    $this->post("{$this->office->url}/expenses", [])->assertSessionHasErrors(['payee', 'amount_paise', 'spent_on', 'category_id', 'paid_from']);
    $this->post("{$this->office->url}/expenses", $this->office->form(['spent_on' => now()->addDays(3)->toDateString()]))->assertSessionHasErrors(['spent_on' => 'The date cannot be in the future.']);
    $this->post("{$this->office->url}/expenses", $this->office->form(['gst_paise' => 90_000]))->assertSessionHasErrors('gst_paise');
});

it('does not take a category of another company', function (): void {
    $other = new Office('Other');
    $this->post("{$this->office->url}/expenses", $this->office->form(['category_id' => $other->category('pantry')]))->assertSessionHasErrors('category_id');
});

it('lets staff see and change only their own', function (): void {
    $arjun = $this->office->add('Arjun', Role::Staff);
    $mine = $this->office->expense([], $arjun);
    $other = $this->office->expense(['payee' => 'Secret Shop']);
    $this->actingAs($arjun);

    $this->get("{$this->office->url}/expenses")->assertInertia(fn ($page) => $page->has('expenses', 1)->where('expenses.0.id', $mine->id)->where('totalPaise', 80_000));
    $this->get("{$this->office->url}/expenses?search=Secret")->assertInertia(fn ($page) => $page->has('expenses', 0));
    $this->get("{$this->office->url}/expenses/{$mine->id}")->assertOk();
    $this->get("{$this->office->url}/expenses/{$other->id}")->assertNotFound();
    $this->put("{$this->office->url}/expenses/{$other->id}", $this->office->form())->assertNotFound();
    $this->get("{$this->office->url}/expenses/new")->assertInertia(fn ($page) => $page->has('payees', 0));
});

it('hides salaries from people without permission', function (): void {
    $salary = $this->office->expense(['payee' => 'Staff salaries', 'category_id' => $this->office->category('salaries')]);
    $priya = $this->office->add('Priya', Role::Accountant);
    $asha = $this->office->add('Asha', Role::Accountant, ['see_salaries']);

    $this->actingAs($priya)->get("{$this->office->url}/expenses/{$salary->id}")->assertNotFound();
    $this->get("{$this->office->url}/expenses")->assertInertia(fn ($page) => $page->has('expenses', 0)->where('totalPaise', 0));
    $this->post("{$this->office->url}/expenses", $this->office->form(['category_id' => $this->office->category('salaries')]))->assertSessionHasErrors('category_id');
    $this->actingAs($asha)->get("{$this->office->url}/expenses/{$salary->id}")->assertOk();
});

it('lets the CA look but not add', function (): void {
    $ca = $this->office->add('Lakshmi', Role::Ca);
    $expense = $this->office->expense();
    $this->actingAs($ca)->get("{$this->office->url}/expenses/{$expense->id}")->assertInertia(fn ($page) => $page->where('canEdit', false));
    $this->post("{$this->office->url}/expenses", $this->office->form())->assertForbidden();
    $this->post("{$this->office->url}/expenses/{$expense->id}/cancel")->assertForbidden();
});

it('cancels and brings back, and never deletes', function (): void {
    $expense = $this->office->expense();
    $this->post("{$this->office->url}/expenses/{$expense->id}/cancel");
    $undo = session('undo');
    $this->get("{$this->office->url}/expenses")->assertInertia(fn ($page) => $page->has('expenses', 0)->where('totalPaise', 0));
    $this->post($undo);
    $this->get("{$this->office->url}/expenses")->assertInertia(fn ($page) => $page->has('expenses', 1));
});

it('shows changes in history with before and after', function (): void {
    $expense = $this->office->expense();
    $this->put("{$this->office->url}/expenses/{$expense->id}", $this->office->form(['amount_paise' => 90_000]));
    $this->get("{$this->office->url}/settings/history")->assertInertia(fn ($page) => $page
        ->where('entries.0.text', fn (string $t) => str_contains($t, '₹900'))->where('entries.0.before', fn (string $t) => str_contains($t, '₹800')));
});

it('adds, renames and hides categories', function (): void {
    $this->post("{$this->office->url}/settings/categories", ['name' => 'Plants', 'group' => 'Office running'])->assertSessionHasNoErrors();
    $this->post("{$this->office->url}/settings/categories", ['name' => 'Plants', 'group' => 'Office running'])->assertSessionHasErrors('name');
    $id = $this->office->category('pantry');
    $this->put("{$this->office->url}/settings/categories/{$id}", ['name' => 'Kitchen', 'hidden' => true])->assertSessionHasNoErrors();
    $this->get("{$this->office->url}/expenses/new")->assertInertia(fn ($page) => $page->where('categories', fn ($list) => $list->pluck('name')->contains('Plants') && ! $list->pluck('name')->contains('Kitchen')));
});
