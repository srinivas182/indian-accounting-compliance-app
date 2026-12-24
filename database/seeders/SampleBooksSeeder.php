<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Bank\Actions\AddStatement;
use App\Modules\Bank\Models\MoneyAccount;
use App\Modules\Bank\Models\Statement;
use App\Modules\Bank\Reading\StatementReader;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\Documents\Models\Document;
use App\Modules\Expenses\Actions\SaveExpense;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Identity\Models\User;
use App\Modules\Invoices\Actions\MakeFinal;
use App\Modules\Invoices\Actions\RecordReceipt;
use App\Modules\Invoices\Actions\SaveDraft;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Settings\Settings;
use App\Support\Company\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/** Six made-up months for "Sample IT Services", to look at full pages. Run it after DatabaseSeeder. */
final class SampleBooksSeeder extends Seeder
{
    /** Payee, category, rupees, day of the month, how it was paid */
    private const MONTHLY = [
        ['Skyline Realty', 'rent', 45_000, 3, 'bank'], ['Net World', 'internet', 2_360, 5, 'upi'], ['Cloud Host', 'hosting', 18_400, 6, 'card'], ['Lakshmi Pantry', 'pantry', 5_200, 8, 'upi'],
        ['Clean Hands', 'housekeeping', 6_000, 9, 'upi'], ['Power Co', 'electricity', 4_800, 11, 'upi'], ['Design Tools', 'software', 7_900, 12, 'card'], ['Hotel Lake View', 'customer_meals', 3_600, 14, 'card'],
    ];

    public function __construct(private readonly CompanyContext $context, private readonly SaveExpense $expense, private readonly SaveDraft $draft, private readonly MakeFinal $final, private readonly RecordReceipt $receipt, private readonly AddStatement $statement, private readonly StatementReader $reader, private readonly Settings $settings) {}

    public function run(): void
    {
        $company = $this->company();
        $this->context->run($company->id, function () use ($company): void {
            $owner = Membership::query()->where('company_id', $company->id)->where('role', Role::Owner)->sole()->user_id;
            $company->update(['gstin' => '29AAGCB7383J1Z4', 'gst_kind' => 'regular']);
            $this->settings->put('lut_number', 'AD290426000000X');
            $this->settings->put('lut_from', '2026-04-01');
            $this->settings->put('lut_until', '2027-03-31');
            $customers = array_map(fn (array $c): Customer => Customer::create($c), [
                ['name' => 'Acme Inc', 'country' => 'US', 'state_code' => null, 'currency' => 'USD', 'address' => '1 Sample Street, Austin', 'email' => 'pay@acme.example'],
                ['name' => 'Bright Retail', 'state_code' => '29', 'address' => '4 Market Road, Bengaluru', 'email' => 'accounts@bright.example'],
                ['name' => 'Coastal Foods', 'state_code' => '27', 'address' => '9 Harbour Road, Mumbai', 'email' => 'office@coastal.example'],
            ]);
            $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
            $rows = [];

            for ($back = 5; $back >= 0; $back--) {
                $month = $today->startOfMonth()->subMonths($back);
                $rows = [...$rows, ...$this->month($month, $today, $owner, $customers, 5 - $back)];
            }

            $this->bank($rows, $owner);
        });
    }

    private function company(): Company
    {
        // The seeder has no signed-in person, so it looks through one who is a member.
        $this->context->actAs(User::query()->where('mobile', DatabaseSeeder::PEOPLE[0][1])->sole()->id);

        return Company::query()->where('name', 'Sample IT Services')->firstOrFail();
    }

    /**
     * @param  list<Customer>  $customers
     * @return list<array{0: string, 1: string, 2: int}> lines for the bank statement: day, words, paise
     */
    private function month(CarbonImmutable $month, CarbonImmutable $today, string $owner, array $customers, int $n): array
    {
        $rows = [];

        foreach (self::MONTHLY as [$payee, $code, $rupees, $day, $how]) {
            $dated = $month->day($day);

            if ($dated->gt($today)) {
                continue;
            }

            $paise = ($rupees + $n * intdiv($rupees, 40)) * 100;
            $e = new Expense;
            $e->added_by = $owner;
            $this->expense->handle($e, ['payee' => $payee, 'amount_paise' => $paise, 'spent_on' => $dated->toDateString(), 'category_id' => Category::query()->where('code', $code)->sole()->id, 'paid_from' => 'company', 'paid_how' => $how, 'no_bill_reason' => $code === 'housekeeping' ? 'Gives no bills' : null]);
            $rows[] = [$dated->toDateString(), 'UPI-'.strtoupper($payee).'-PAYMENT', -$paise];
        }

        foreach ([[0, 250_000, 2, 0], [1, 14_000_000 + $n * 500_000, 4, 1800], [2, 6_500_000, 10, 1800]] as [$who, $rate, $day, $gst]) {
            $dated = $month->day($day);

            if ($dated->gt($today)) {
                continue;
            }

            $invoice = $this->draft->handle(new Invoice, ['made_by' => $owner, 'customer_id' => $customers[$who]->id, 'dated' => $dated, 'due_on' => $dated->addDays(15), 'currency' => $who === 0 ? 'USD' : 'INR', 'inr_rate_micros' => $who === 0 ? 84_500_000 : 1_000_000], [['description' => 'Software development, '.$month->format('F Y'), 'sac' => '998314', 'quantity_thousandths' => 1000, 'rate' => $rate, 'gst_rate_hundredths' => $gst]]);
            $invoice = $this->final->handle($invoice);
            $paidOn = $dated->addDays(17);

            // Coastal Foods stopped paying two months ago.
            if ($paidOn->gt($today) || ($who === 2 && $n >= 3)) {
                continue;
            }

            $tds = $who === 0 ? 0 : intdiv($rate, 10);
            $came = $who === 0 ? intdiv($invoice->total * 841, 10) : $invoice->total - $tds;
            $this->receipt->handle($invoice, $paidOn->toDateString(), $came, $tds, 0, $who === 0 ? $invoice->total : null);
            $rows[] = [$paidOn->toDateString(), 'NEFT-'.strtoupper($customers[$who]->name).'-'.$invoice->number, $came];
        }

        foreach ([[24, 'NEFT SALARY '.strtoupper($month->format('M')), -13_150_000], [20, 'GST PMT CBIC', -2_200_000], [26, 'SMS ALERT CHGS', -1_770], [16, 'UPI-ROHAN DAS-9876', -250_000]] as [$day, $words, $paise]) {
            if ($month->day($day)->lte($today)) {
                $rows[] = [$month->day($day)->toDateString(), $words, $paise];
            }
        }

        return $rows;
    }

    /** @param list<array{0: string, 1: string, 2: int}> $rows */
    private function bank(array $rows, string $owner): void
    {
        usort($rows, fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $balance = 40_000_000;
        $csv = "Date,Narration,Ref No,Debit,Credit,Balance\n";

        foreach ($rows as [$day, $words, $paise]) {
            $balance += $paise;
            $csv .= CarbonImmutable::parse($day)->format('d/m/Y').",{$words},,".($paise < 0 ? sprintf('%.2F,', -$paise / 100) : sprintf(',%.2F', $paise / 100)).sprintf(",%.2F\n", $balance / 100);
        }

        $path = "companies/{$this->context->requireCompanyId()}/sample.csv";
        Storage::disk(Document::disk())->put($path, $csv);
        $file = (string) tempnam(sys_get_temp_dir(), 'sample').'.csv';
        file_put_contents($file, $csv);
        $account = MoneyAccount::create(['name' => 'Sample Bank current account', 'kind' => 'bank', 'last4' => '1234']);
        $document = Document::create(['added_by' => $owner, 'path' => $path, 'name' => 'sample-statement.csv', 'mime' => 'text/csv', 'bytes' => strlen($csv), 'sha256' => hash('sha256', $csv), 'reading' => 'done']);
        $this->statement->handle(Statement::create(['account_id' => $account->id, 'document_id' => $document->id, 'added_by' => $owner]), $this->reader->read($file));
        @unlink($file);
    }
}
