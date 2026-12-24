<?php

declare(strict_types=1);

use App\Modules\Bank\Enums\Means;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\MoneyAccount;
use App\Modules\Bank\Models\Statement;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Months\MonthCheck;
use App\Modules\Questions\Models\Question;
use App\Support\Messages\DeliverMessage;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Office;

beforeEach(function (): void {
    Storage::fake('local');
    Queue::fake([DeliverMessage::class]);
    $this->travelTo('2026-12-24 06:00:00');
    $this->office = new Office;
    $this->priya = $this->office->add('Priya', Role::Accountant);
    $this->arjun = $this->office->add('Arjun', Role::Staff);
    $this->lakshmi = $this->office->add('Lakshmi', Role::Ca);
    $this->url = $this->office->url;
    $this->question = fn (): Question => $this->office->in(fn () => Question::query()->sole());
    $this->told = fn (string $email): int => Queue::pushed(DeliverMessage::class, fn (DeliverMessage $j) => $j->to === $email)->count();
    $this->counts = fn (string $month): array => $this->office->in(fn () => array_column(app(MonthCheck::class)->for(CarbonImmutable::parse($month)), 'count', 'id'));
    $this->close = fn (string $month = '2026-11', ?string $note = 'As agreed') => $this->post("{$this->url}/close", ['month' => $month, 'note' => $note]);
});

it('takes a question from the CA to the accountant and back', function (): void {
    $expense = $this->office->expense(['spent_on' => '2026-11-10', 'amount_paise' => 240_000]);
    $this->actingAs($this->lakshmi)->post("{$this->url}/questions", ['type' => 'Expense', 'id' => $expense->id, 'body' => 'Is this for the office?'])->assertSessionHas('done', 'Sent to Priya.');
    $q = ($this->question)();
    expect($q)->assigned_to->toBe($this->priya->id)->about->toBe('₹2,400 to City Computers')->state->toBe('open')->and($q->month->toDateString())->toBe('2026-11-01')->and(($this->told)($this->priya->email))->toBe(1);
    expect(($this->counts)('2026-11-01')['questions'])->toBe(1);

    $this->actingAs($this->priya)->get("{$this->url}/questions")->assertInertia(fn ($page) => $page->where('questions.0.forMe', true)->where('questions.0.path', "/expenses/{$expense->id}"));
    $this->post("{$this->url}/questions/{$q->id}/close")->assertForbidden();
    $this->post("{$this->url}/questions/{$q->id}/answer", ['body' => 'Yes, the printer.'])->assertSessionHasNoErrors();
    expect(($this->question)()->state)->toBe('answered')->and(($this->told)($this->lakshmi->email))->toBe(1);
    $this->actingAs($this->lakshmi)->post("{$this->url}/questions/{$q->id}/close");
    expect(($this->question)()->state)->toBe('closed')->and(($this->counts)('2026-11-01')['questions'])->toBe(0);
    $this->post("{$this->url}/questions/{$q->id}/answer", ['body' => 'x'])->assertSessionHasErrors('body');
});

it('never shows a question or an entry to someone who may not see it', function (): void {
    $salary = $this->office->expense(['payee' => 'Asha', 'category_id' => $this->office->category('salaries')]);
    $this->actingAs($this->lakshmi)->post("{$this->url}/questions", ['type' => 'Expense', 'id' => $salary->id, 'body' => 'x'])->assertNotFound();
    // The owner asks about a salary: the accountant may not see it, so nobody is left to answer.
    $this->actingAs($this->office->owner)->post("{$this->url}/questions", ['type' => 'Expense', 'id' => $salary->id, 'body' => 'x'])->assertSessionHasErrors('body');
    $this->post("{$this->url}/questions", ['type' => 'Expense', 'id' => $salary->id, 'to' => $this->priya->id, 'body' => 'x'])->assertSessionHasErrors('body');

    $other = $this->office->expense();
    $this->post("{$this->url}/questions", ['type' => 'Expense', 'id' => $other->id, 'body' => 'Why?', 'to' => $this->arjun->id])->assertSessionHasErrors('body');
    $own = $this->office->expense(['payee' => 'Cafe'], $this->arjun);
    $this->post("{$this->url}/questions", ['type' => 'Expense', 'id' => $own->id, 'body' => 'Who was there?', 'to' => $this->arjun->id])->assertSessionHasNoErrors();
    $id = ($this->question)()->id;
    $this->actingAs($this->priya)->post("{$this->url}/questions/{$id}/answer", ['body' => 'x'])->assertNotFound();
    $this->actingAs($this->arjun)->post("{$this->url}/questions", ['body' => 'x'])->assertForbidden();
    $this->get("{$this->url}/questions")->assertInertia(fn ($page) => $page->has('questions', 1));

    // He answers in the chat.
    $ask = fn (array $in) => $this->postJson("{$this->url}/ask", $in)->assertOk()->json('text');
    expect($ask(['choice' => "reply:{$id}"]))->toContain('Who was there?')->and($ask(['text' => 'Two people from Acme']))->toBe('Sent. Thank you.')->and(($this->question)()->state)->toBe('answered');
});

it('lists what is missing in a month', function (): void {
    $this->office->in(fn () => MoneyAccount::create(['name' => 'Main', 'kind' => 'bank']));
    $this->office->expense(['spent_on' => '2026-11-10']); // No bill and no reason
    $this->office->expense(['spent_on' => '2026-11-11', 'payee' => 'Raju', 'no_bill_reason' => 'Auto']);
    $this->office->in(fn () => Expense::create(['added_by' => $this->office->owner->id, 'spent_on' => '2026-11-12']));
    expect(($this->counts)('2026-11-01'))->toMatchArray(['statements' => 1, 'lines' => 0, 'drafts' => 1, 'proof' => 1, 'fira' => 0, 'questions' => 0])->not->toHaveKey('salary');
    $this->actingAs($this->office->owner)->get("{$this->url}/expenses?month=2026-11&show=no-proof")->assertInertia(fn ($page) => $page->has('expenses', 1));
    ($this->close)(note: null)->assertSessionHasErrors('note');
    ($this->close)('2026-12')->assertSessionHasErrors('note'); // Not over yet
});

it('closes a month, and nothing in it can change until it is opened again', function (): void {
    $this->actingAs($this->office->owner);
    $november = $this->office->expense(['spent_on' => '2026-11-10', 'payee' => 'Rent Co', 'paid_from' => 'not_paid', 'paid_how' => null]);
    $december = $this->office->expense(['spent_on' => '2026-12-10', 'payee' => 'Later']);
    ($this->close)()->assertSessionHas('done', 'November 2026 is closed.');
    expect(($this->told)($this->lakshmi->email))->toBe(1);

    $form = $this->office->form(['payee' => 'Rent Co', 'spent_on' => '2026-11-10', 'amount_paise' => 1]);
    $this->put("{$this->url}/expenses/{$november->id}", $form)->assertSessionHasErrors('month');
    $this->post("{$this->url}/expenses/{$november->id}/cancel")->assertSessionHasErrors();
    $this->post("{$this->url}/expenses", $this->office->form(['payee' => 'New', 'spent_on' => '2026-11-20']))->assertSessionHasErrors('month');
    $this->put("{$this->url}/expenses/{$december->id}", $this->office->form(['payee' => 'Later', 'spent_on' => '2026-11-30']))->assertSessionHasErrors('month');
    $fresh = $this->office->in(fn () => Expense::query()->findOrFail($november->id));
    expect($fresh)->amount_paise->toBe(80_000)->cancelled_at->toBeNull();

    // Paying it now does not change the closed month.
    $this->post("{$this->url}/to-pay/{$november->id}/paid", ['paid_how' => 'bank'])->assertSessionHasNoErrors();

    $this->actingAs($this->priya)->post("{$this->url}/close/open", ['month' => '2026-11', 'reason' => 'x'])->assertForbidden();
    $this->actingAs($this->lakshmi)->post("{$this->url}/close/open", ['month' => '2026-11', 'reason' => ''])->assertSessionHasErrors('reason');
    $this->post("{$this->url}/close/open", ['month' => '2026-11', 'reason' => 'A bill came late'])->assertSessionHasNoErrors();
    $this->actingAs($this->office->owner)->post("{$this->url}/expenses/{$november->id}/cancel")->assertSessionHasNoErrors();
    ($this->close)()->assertSessionHasNoErrors(); // And closed a second time
});

it('protects bank lines, and an import after closing does not stop', function (): void {
    $this->actingAs($this->office->owner);
    $account = $this->office->in(fn () => MoneyAccount::create(['name' => 'Main', 'kind' => 'bank']));
    $import = function (string $rows) use ($account): void {
        $this->post("{$this->url}/bank/statements", ['account_id' => $account->id, 'file' => UploadedFile::fake()->createWithContent('s.csv', "Date,Narration,Ref No,Debit,Credit\n{$rows}")]);
        $id = $this->office->in(fn () => Statement::query()->where('status', 'checking')->latest('id')->firstOrFail()->id);
        $this->post("{$this->url}/bank/statements/{$id}/add");
    };
    $import("28/11/2026,UPI-RAJU AUTO,,350,\n");
    $line = $this->office->in(fn () => BankLine::query()->sole());
    ($this->close)();
    $this->post("{$this->url}/bank/lines/{$line->id}/explain", ['means' => 'transfer'])->assertSessionHasErrors();
    expect($this->office->in(fn () => $line->fresh()))->state->toBe('open')->means->toBe(Means::Cost);

    // An expense in December with the same amount wants the November line: it stays open.
    $this->post("{$this->url}/expenses", $this->office->form(['payee' => 'Raju Auto', 'amount_paise' => 35_000, 'spent_on' => '2026-12-01']))->assertSessionHasNoErrors();
    expect($this->office->in(fn () => $line->fresh())->state)->toBe('open');
    $import("02/12/2026,X LTD,,10,\n");
    expect($this->office->in(fn () => BankLine::query()->count()))->toBe(2);
    $import("29/11/2026,Y LTD,,10,\n");
    expect($this->office->in(fn () => BankLine::query()->count()))->toBe(2);
    $statement = $this->office->in(fn () => $line->statement_id);
    $this->delete("{$this->url}/bank/statements/{$statement}");
    expect($this->office->in(fn () => BankLine::query()->count()))->toBe(2);
});

it('tells the CA that the month is ready', function (): void {
    $this->actingAs($this->priya)->post("{$this->url}/close/ready", ['month' => '2026-11'])->assertSessionHas('done', 'Your CA is told.');
    expect(($this->told)($this->lakshmi->email))->toBe(1)->and(($this->told)($this->office->owner->email))->toBe(0);
    $this->office->in(fn () => Membership::query()->where('role', Role::Ca)->update(['ended_at' => now()]));
    $this->post("{$this->url}/close/ready", ['month' => '2026-11'])->assertSessionHasErrors('note');
    $this->actingAs($this->arjun)->get("{$this->url}/close")->assertForbidden();
});
