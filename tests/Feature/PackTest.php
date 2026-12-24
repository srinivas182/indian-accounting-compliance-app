<?php

declare(strict_types=1);

use App\Modules\Bank\Models\MoneyAccount;
use App\Modules\Bank\Models\Statement;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\DailyNote\SendDailyNote;
use App\Modules\Documents\Actions\StoreDocument;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Packs\Jobs\RemoveOldPacks;
use App\Modules\Packs\Models\Pack;
use App\Modules\Settings\Settings;
use App\Modules\TaxDates\TaxDates;
use App\Support\Messages\DeliverMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Office;

beforeEach(function (): void {
    Storage::fake('local');
    Queue::fake([DeliverMessage::class]);
    $this->travelTo('2026-12-24 06:00:00');
    $this->office = new Office('Sample IT', ['gstin' => '29AAGCB7383J1Z4', 'gst_kind' => 'regular', 'state_code' => '29', 'address' => 'Road 1']);
    $this->actingAs($this->office->owner);
    $this->url = $this->office->url;
    /** Makes a pack, downloads it, and returns [names of files, sheets as rows]. */
    $this->pack = function (array $what = ['month' => '2026-12']): array {
        $this->post("{$this->url}/close/packs", $what)->assertSessionHasNoErrors();
        $pack = $this->office->in(fn () => Pack::query()->latest('id')->firstOrFail());
        expect($pack->state)->toBe('ready');
        file_put_contents($file = tempnam(sys_get_temp_dir(), 'z'), $this->get("{$this->url}/close/packs/{$pack->id}")->assertOk()->streamedContent());
        $zip = new ZipArchive;
        $zip->open($file);
        $names = array_map(fn (int $i): string => (string) $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        file_put_contents($index = tempnam(sys_get_temp_dir(), 'x').'.xlsx', $zip->getFromName('Index.xlsx'));
        $book = IOFactory::load($index);
        $sheets = [];
        foreach ($book->getSheetNames() as $name) {
            $sheets[$name] = $book->getSheetByName($name)->toArray(null, false, false);
        }
        sort($names);

        return [$names, $sheets, $pack];
    };
    $this->dates = fn (): array => $this->office->in(fn () => array_column(app(TaxDates::class)->around(), 'due', 'id'));
});

it('puts every entry and file of the month in one pack', function (): void {
    $bill = $this->office->in(fn () => app(StoreDocument::class)->bytes((string) file_get_contents(base_path('tests/Fixtures/bills/city-computers.pdf')), 'b.pdf'));
    $one = $this->office->expense(['payee' => 'City/Computers: "A"', 'amount_paise' => 240_050]);
    $this->office->in(fn () => $one->update(['bill_id' => $bill->id]));
    $two = $this->office->expense(['payee' => 'City Computers A', 'amount_paise' => 240_010, 'no_bill_reason' => null]);
    $this->office->in(fn () => $two->update(['bill_id' => $bill->id])); // The same name after cleaning
    $this->office->expense(['payee' => '=Raju', 'amount_paise' => 35_000, 'no_bill_reason' => 'Auto']);
    $this->office->expense(['payee' => 'Nobody', 'amount_paise' => 1_000]);
    $this->office->expense(['payee' => 'Old', 'spent_on' => '2026-11-30']);
    $c = $this->office->in(fn () => Customer::create(['name' => 'Bright', 'state_code' => '29', 'address' => 'x']));
    $this->post("{$this->url}/invoices", ['customer_id' => $c->id, 'dated' => '2026-12-05', 'lines' => [['description' => 'Web', 'sac' => '998314', 'quantity' => 1, 'rate' => 10_000_000, 'gst' => '1800']]]);
    $i = $this->office->in(fn () => Invoice::query()->sole());
    $this->post("{$this->url}/invoices/{$i->id}/final");
    $this->post("{$this->url}/invoices/{$i->id}/receive", ['dated' => '2026-12-20', 'received_paise' => 10_800_000, 'tds_paise' => 1_000_000]);

    [$names, $sheets, $pack] = ($this->pack)();
    expect($names)->toHaveCount(5)->toContain('2 Invoices/Invoice-INV-26-27-0001.pdf', '3 Bills/2026-12-24 City Computers A 2400.pdf', '3 Bills/2026-12-24 City Computers A 2400 (2).pdf', '4 Vouchers/V-26-27-0001 Raju.pdf')
        ->and($pack->files)->toBe(4)->and($pack->fileName())->toBe('2026-12-pack-INCOMPLETE.zip');
    $out = collect($sheets['Money out'])->skip(1)->keyBy(fn (array $r): string => (string) $r[5]); // By amount
    expect($out)->toHaveCount(4)->and($out[350][1])->toBe('=Raju')->and($out[350][15])->toBe('Voucher V/26-27/0001')->and($out[10][15])->toBe('MISSING')
        ->and($out['2400.5'][17])->toBeIn($names)->and($out['2400.1'][17])->toBeIn($names)->not->toBe($out['2400.5'][17]);
    expect($sheets['Invoices'][1][12])->toEqual(118_000)->and($sheets['GST summary'][1][7])->toEqual(18_000)->and($sheets['Money in'][1][4])->toEqual(10_000);
    expect(collect($sheets['Summary'])->pluck(1)->implode(' '))->toContain('INCOMPLETE')->toContain('MISSING. 1 expense needs a bill');
});

it('leaves salaries out for people who may not see them, also in bank lines', function (): void {
    $account = $this->office->in(fn () => MoneyAccount::create(['name' => 'Main', 'kind' => 'bank']));
    $this->post("{$this->url}/bank/statements", ['account_id' => $account->id, 'file' => UploadedFile::fake()->createWithContent('s.csv', "Date,Narration,Ref No,Debit,Credit\n10/12/2026,NEFT SALARY ASHA,,52500,\n11/12/2026,SMS ALERT CHGS,,17,\n")]);
    $s = $this->office->in(fn () => Statement::query()->sole());
    $this->post("{$this->url}/bank/statements/{$s->id}/add");
    $this->office->expense(['payee' => 'Asha', 'category_id' => $this->office->category('bonus')]);
    [$names, $sheets, $full] = ($this->pack)();
    expect($sheets)->toHaveKey('Salaries')->and(json_encode($sheets))->toContain('ASHA')->toContain('52500')->and(collect($names)->filter(fn ($n) => str_starts_with($n, '1 Bank')))->toHaveCount(1);

    $this->actingAs($this->office->add('Lakshmi', Role::Ca));
    [$names, $sheets] = ($this->pack)();
    expect($sheets)->not->toHaveKey('Salaries')->and(json_encode($sheets))->not->toContain('ASHA')->not->toContain('Asha')->not->toContain('52500')->toContain('hidden')->and(collect($names)->filter(fn ($n) => str_starts_with($n, '1 Bank')))->toHaveCount(0);
    $this->get("{$this->url}/close/packs/{$full->id}")->assertNotFound();
    $this->get("{$this->url}/close/packs")->assertInertia(fn ($page) => $page->has('packs', 1)->where('mayTakeAll', false));
    $this->post("{$this->url}/close/packs", ['all' => true])->assertForbidden();
    $this->actingAs($this->office->add('Priya', Role::Accountant))->get("{$this->url}/close/packs")->assertForbidden();
});

it('gives the owner everything, and removes old packs', function (): void {
    $this->office->expense(['spent_on' => '2025-05-01', 'no_bill_reason' => 'None']);
    $this->office->expense(['payee' => 'New']);
    [, $sheets, $pack] = ($this->pack)(['all' => true]);
    expect($sheets['Money out'])->toHaveCount(3)->and($sheets)->toHaveKeys(['Customers', 'Shops and providers', 'Ended vouchers'])->and($pack->from_day->toDateString())->toBe('2025-05-01');
    Storage::disk('local')->assertExists($pack->path);
    $this->travel(31)->days();
    RemoveOldPacks::dispatchSync($this->office->company->id);
    Storage::disk('local')->assertMissing($pack->path);
    expect($this->office->in(fn () => Pack::query()->count()))->toBe(0);
});

it('knows the usual tax dates for each kind of company', function (): void {
    expect(($this->dates)())->toBe(['gstr1:2026-12' => '2027-01-11', 'gstr3b:2026-12' => '2027-01-20', 'gstr1:2027-01' => '2027-02-11', 'gstr3b:2027-01' => '2027-02-20']);
    $this->office->in(function (): void {
        foreach (['gst_quarterly', 'cuts_tds', 'has_pf_esi', 'pays_advance_tax'] as $key) {
            app(Settings::class)->put($key, true);
        }
        Customer::create(['name' => 'Acme', 'country' => 'US', 'currency' => 'USD', 'address' => 'x']);
    });
    expect(($this->dates)())->toMatchArray(['tds:2026-12' => '2027-01-07', 'gstr1:2026-12' => '2027-01-13', 'pfesi:2026-12' => '2027-01-15', 'gstr3b:2026-12' => '2027-01-22', 'tdsreturn:2026-12' => '2027-01-31']);
    $this->travelTo('2027-04-02 06:00:00');
    expect(($this->dates)())->toMatchArray(['advance:2027-03' => '2027-03-15', 'lut:2027-03' => '2027-03-31', 'tds:2027-03' => '2027-04-30', 'tdsreturn:2027-03' => '2027-05-31']);
    $this->office->in(fn () => $this->office->company->update(['gst_kind' => 'composition']));
    expect(($this->dates)())->toHaveKey('cmp08:2027-03')->not->toHaveKey('gstr3b:2027-03');
});

it('marks a tax date as done, and can take it back', function (): void {
    $this->post("{$this->url}/close/tax-dates/done", ['what' => 'nonsense'])->assertNotFound();
    $undo = $this->post("{$this->url}/close/tax-dates/done", ['what' => 'gstr1:2026-12'])->assertSessionHasNoErrors()->getSession()->get('undo');
    $this->get("{$this->url}/close/tax-dates")->assertInertia(fn ($page) => $page->where('dates.0.done', true));
    $this->post($undo);
    $this->get("{$this->url}/close/tax-dates")->assertInertia(fn ($page) => $page->where('dates.0.done', false));
    $this->travelTo('2027-01-12 06:00:00');
    $this->get($this->url)->assertInertia(fn ($page) => $page->where('risks', fn ($r) => collect($r)->firstWhere('id', 'tax:gstr1:2026-12')['level'] === 'high'));
});

it('sends each person one message with only their own work', function (): void {
    $arjun = $this->office->add('Arjun', Role::Staff);
    $priya = $this->office->add('Priya', Role::Accountant);
    $idle = $this->office->add('Idle', Role::Staff);
    $this->office->in(fn () => Expense::create(['added_by' => $arjun->id]));
    $this->office->expense(['payee' => 'Late Ltd', 'paid_from' => 'not_paid', 'paid_how' => null, 'due_on' => '2026-12-20']);
    $this->office->in(fn () => app(Settings::class)->put('approval_limit_paise', 0));
    $this->office->expense(['payee' => 'Cafe'], $arjun);
    expect($this->office->in(fn () => Expense::query()->where('status', ExpenseStatus::Waiting)->count()))->toBe(1);
    Queue::fake([DeliverMessage::class]);
    SendDailyNote::dispatchSync($this->office->company->id);
    SendDailyNote::dispatchSync($this->office->company->id); // Never twice on one day
    $sent = Queue::pushed(DeliverMessage::class)->mapWithKeys(fn (DeliverMessage $j) => [$j->to => $j->message->lines]);
    expect($sent)->toHaveCount(3)->not->toHaveKey($idle->email)
        ->and($sent[$arjun->email])->toBe(['One bill is not finished.'])
        ->and($sent[$priya->email])->toBe(['One bill is not finished.', 'One bill is due.'])
        ->and($sent[$this->office->owner->email])->toBe(['One expense waits for your approval.', 'One bill is due.']);
    $this->office->in(fn () => app(Settings::class)->put('daily_note', false));
    $this->travel(1)->days();
    Queue::fake([DeliverMessage::class]);
    SendDailyNote::dispatchSync($this->office->company->id);
    Queue::assertNothingPushed();
});

it('shows a CA all clients, the busiest first', function (): void {
    $lakshmi = $this->office->add('Lakshmi', Role::Ca);
    $this->actingAs($lakshmi)->get('/home')->assertRedirect(); // One client: straight in
    $second = new Office('Busy Ltd', ['gstin' => '29AAACB1234C1Z5', 'gst_kind' => 'regular', 'state_code' => '29']);
    $second->in(fn () => Membership::create(['company_id' => $second->company->id, 'user_id' => $lakshmi->id, 'role' => Role::Ca]));
    $this->travelTo('2027-01-10 06:00:00');
    $this->office->in(fn () => $this->office->company->update(['gstin' => null, 'gst_kind' => 'none']));
    $this->get('/home')->assertInertia(fn ($page) => $page->where('companies.0.name', 'Busy Ltd')->where('companies.0.waiting', 1)->where('companies.0.first', 'Sales return (GSTR-1) is due tomorrow')->where('companies.1.waiting', 0));
});
