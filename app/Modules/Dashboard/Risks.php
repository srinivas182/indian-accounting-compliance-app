<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Modules\Approvals\Approvers;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\MoneyAccount;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Support\PaymentWarnings;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\Receipt;
use App\Modules\Invoices\Support\Receivables;
use App\Modules\Settings\Settings;
use App\Modules\TaxDates\TaxDates;
use App\Support\Money\Rupees;
use Carbon\CarbonImmutable;

/**
 * What needs attention now, the most serious first. Fixed rules, no AI.
 * Each one says what is wrong, how much money it is about, and gives one button.
 *
 * @phpstan-type Risk array{id: string, level: 'high'|'medium'|'low', title: string, detail: string, paise: int|null, button: string, path: string}
 */
final readonly class Risks
{
    private const ORDER = ['high' => 0, 'medium' => 1, 'low' => 2];

    /** Money for exported services should arrive within nine months of the invoice. We speak up a month before. */
    private const EXPORT_DAYS = 240;

    public function __construct(private CurrentMember $member, private Approvers $approvers, private PaymentWarnings $warnings, private Settings $settings, private Books $books, private Cash $cash, private TaxDates $taxDates) {}

    /** @return list<Risk> only what this person may see */
    public function all(): array
    {
        $risks = array_values(array_filter([
            $this->approvals(),
            ...($this->member->may(Ability::PayPeople) ? [...$this->bills(), $this->billsLate()] : []),
            ...($this->member->may(Ability::SeeInvoices) ? [$this->customersLate(), $this->exportMoney(), $this->fira(), $this->lut()] : []),
            ...$this->taxes(),
            ...($this->member->may(Ability::MatchBank) ? [$this->bankLines(), $this->cardStatement(), $this->oldStatement()] : []),
            ...($this->member->may(Ability::SeeProfit) ? [$this->oneCustomer(), $this->cashLeft()] : []),
        ]));
        usort($risks, fn (array $a, array $b): int => [self::ORDER[$a['level']], -(int) $a['paise']] <=> [self::ORDER[$b['level']], -(int) $b['paise']]);

        return $risks;
    }

    /** @return Risk|null */
    private function approvals(): ?array
    {
        $waiting = Expense::query()->visible()->where('status', ExpenseStatus::Waiting)->whereNull('cancelled_at')->get()->filter(fn (Expense $e): bool => $this->approvers->may($this->member->get(), $e));

        if ($waiting->isEmpty()) {
            return null;
        }

        $days = (int) $waiting->min('asked_at')?->diffInDays(now());

        return $this->risk('approvals', $days >= 3 ? 'high' : 'medium', $waiting->count() === 1 ? 'One expense waits for you' : "{$waiting->count()} expenses wait for you",
            $days === 0 ? 'Someone needs your answer.' : "The first one waits since {$days} ".($days === 1 ? 'day.' : 'days.'), (int) $waiting->sum('amount_paise'), 'Decide', '/approvals');
    }

    /** @return list<Risk> */
    private function bills(): array
    {
        $risks = [];

        foreach (Expense::query()->visible()->with('payee', 'bill')->where('paid_from', PaidFrom::NotPaid)->whereIn('status', [ExpenseStatus::Approved, ExpenseStatus::Waiting])->whereNull('cancelled_at')->limit(200)->get() as $bill) {
            foreach ($this->warnings->for($bill) as $warning) {
                $isAccount = str_starts_with($warning, 'The bank account');
                $risks[] = $this->risk("bill:{$bill->id}:".($isAccount ? 'account' : 'amount'), $isAccount ? 'high' : 'medium', $isAccount ? "{$bill->payee?->name} has a new bank account" : "Unusual bill from {$bill->payee?->name}", $warning, (int) $bill->amount_paise, 'Check the bill', "/expenses/{$bill->id}");
            }
        }

        return $risks;
    }

    /** @return Risk|null */
    private function billsLate(): ?array
    {
        $late = Expense::query()->visible()->where('paid_from', PaidFrom::NotPaid)->where('status', ExpenseStatus::Approved)->whereNull('cancelled_at')->whereDate('due_on', '<', now('Asia/Kolkata')->toDateString())->get();

        return $late->isEmpty() ? null : $this->risk('late_bills', 'medium', $late->count() === 1 ? 'One bill is late' : "{$late->count()} bills are late", 'Late payment can cost a fee or the service.', (int) $late->sum('amount_paise'), 'See bills to pay', '/to-pay');
    }

    /** @return Risk|null */
    private function customersLate(): ?array
    {
        $late = array_values(array_filter(Receivables::open(), fn (array $o): bool => $o['lateDays'] > 0));

        if ($late === []) {
            return null;
        }

        usort($late, fn (array $a, array $b): int => $b['lateDays'] <=> $a['lateDays']);
        [$name, $days] = [$late[0]['invoice']->customer->name, $late[0]['lateDays']];
        $count = count($late);

        return $this->risk('late_customers', $days > 30 ? 'high' : 'medium', $count === 1 ? "{$name} is late" : "{$count} invoices are late", "{$name} is {$days} ".($days === 1 ? 'day' : 'days').' late.', array_sum(array_column($late, 'leftPaise')), $count === 1 ? 'Open the invoice' : 'See invoices', $count === 1 ? "/invoices/{$late[0]['invoice']->id}" : '/invoices');
    }

    /** @return Risk|null */
    private function exportMoney(): ?array
    {
        $old = array_values(array_filter(Receivables::open(), fn (array $o): bool => $o['invoice']->currency !== 'INR' && $o['invoice']->dated->lt(now()->subDays(self::EXPORT_DAYS))));

        return $old === [] ? null : $this->risk('export_money', 'high', 'Money from abroad is due soon by rule', "{$old[0]['invoice']->number} is from {$old[0]['invoice']->dated->format('j M Y')}. Export money should arrive within a fixed time. Ask your CA.", array_sum(array_column($old, 'leftPaise')), 'Open the invoice', "/invoices/{$old[0]['invoice']->id}");
    }

    /** @return Risk|null */
    private function fira(): ?array
    {
        $without = Receipt::query()->whereNull('cancelled_at')->whereNull('fira_id')->whereIn('invoice_id', Invoice::query()->where('currency', '!=', 'INR')->select('id'))->orderBy('dated')->get();
        $first = $without->first();

        return $first === null ? null : $this->risk('fira', 'low', $without->count() === 1 ? 'A bank certificate is missing' : "{$without->count()} bank certificates are missing", 'Ask your bank for the FIRA or FIRC. It proves the export.', (int) $without->sum('received_paise'), 'Add it', "/invoices/{$first->invoice_id}");
    }

    /** @return list<Risk> */
    private function taxes(): array
    {
        if (! $this->member->may(Ability::SeeInvoices)) {
            return [];
        }

        return array_values(array_map(fn (array $d): array => $this->risk("tax:{$d['id']}", $d['days'] < 0 ? 'high' : 'medium', $d['title'].match (true) {
            $d['days'] < 0 => ' is late', $d['days'] === 0 => ' is due today', $d['days'] === 1 => ' is due tomorrow', default => " is due in {$d['days']} days",
        }, "{$d['about']}. Confirm it with your CA.", null, 'See tax dates', '/close/tax-dates'), array_filter($this->taxDates->around(30, 5), fn (array $d): bool => ! $d['done'])));
    }

    /** @return Risk|null */
    private function lut(): ?array
    {
        if (! Customer::query()->where('country', '!=', 'IN')->exists()) {
            return null;
        }

        $until = $this->settings->text('lut_until');
        $days = $until === '' ? null : (int) now('Asia/Kolkata')->startOfDay()->diffInDays(CarbonImmutable::parse($until, 'Asia/Kolkata'), false);

        return match (true) {
            $days === null => $this->risk('lut', 'medium', 'No LUT saved', 'Without a LUT, GST is charged on exports.', null, 'Add your LUT', '/settings/exports'),
            $days < 0 => $this->risk('lut', 'high', 'Your LUT has expired', 'New export invoices will have GST until you add a new one.', null, 'Add your LUT', '/settings/exports'),
            $days <= 45 => $this->risk('lut', 'medium', "Your LUT ends in {$days} ".($days === 1 ? 'day' : 'days'), 'Ask your CA for the new one.', null, 'Add your LUT', '/settings/exports'),
            default => null,
        };
    }

    /** @return Risk|null */
    private function bankLines(): ?array
    {
        $open = BankLine::query()->open();
        $count = $open->count();

        return $count === 0 ? null : $this->risk('bank_lines', 'medium', $count === 1 ? 'One payment needs a bill or an answer' : "{$count} payments need a bill or an answer", 'Until then they are not in your profit.', (int) $open->selectRaw('sum(abs(amount_paise)) as sum')->value('sum'), 'Go one by one', '/bank');
    }

    /** @return Risk|null */
    private function cardStatement(): ?array
    {
        $paid = -(int) BankLine::query()->whereIn('category_id', Category::query()->where('code', 'card_payment')->select('id'))->whereDoesntHave('matches')->where('dated', '>', now()->subMonths(3))->sum('amount_paise');

        return $paid <= 0 ? null : $this->risk('card_statement', 'medium', 'A card statement is missing', 'The bank paid a credit card. We do not know what was bought.', $paid, 'Add the statement', '/bank');
    }

    /** @return Risk|null */
    private function oldStatement(): ?array
    {
        $upTo = $this->cash->now()['upTo'];
        $days = $upTo === null ? 0 : (int) CarbonImmutable::parse($upTo)->diffInDays(now());

        return match (true) {
            $upTo === null && MoneyAccount::query()->doesntExist() => $this->risk('no_statement', 'low', 'Add your first bank statement', 'Then we can match payments and show your cash.', null, 'Add a statement', '/bank'),
            $days > 35 => $this->risk('old_statement', 'low', 'Your bank statement is old', "The last one ends {$days} days ago.", null, 'Add a new one', '/bank'),
            default => null,
        };
    }

    /** @return Risk|null */
    private function oneCustomer(): ?array
    {
        $sales = [];

        foreach (Invoice::query()->final()->whereDate('dated', '>', now()->subYear())->get(['id', 'customer_id', 'kind', 'net', 'inr_rate_micros']) as $i) {
            $sales[$i->customer_id] = ($sales[$i->customer_id] ?? 0) + ($i->kind === 'credit_note' ? -1 : 1) * intdiv($i->net * $i->inr_rate_micros, 1_000_000);
        }

        $all = array_sum($sales);

        // With one or two customers it says nothing new.
        if (count($sales) < 3 || $all <= 0) {
            return null;
        }

        arsort($sales);
        $share = intdiv((int) reset($sales) * 100, $all);

        return $share < 50 ? null : $this->risk('one_customer', $share >= 70 ? 'high' : 'medium', "{$share}% of your sales come from one customer", Customer::query()->whereKey((string) array_key_first($sales))->value('name').'. If they leave, most of your income leaves too.', (int) reset($sales), 'See invoices', '/invoices');
    }

    /** @return Risk|null */
    private function cashLeft(): ?array
    {
        $bank = $this->cash->now()['bankPaise'];
        $first = CarbonImmutable::now('Asia/Kolkata')->startOfMonth()->subMonths(3);
        $costs = array_sum(array_map(fn (Entry $e): int => $e->isIncome ? 0 : $e->paise, $this->books->between($first, $first->addMonths(2)->endOfMonth())));

        if ($bank === null || $costs <= 0) {
            return null;
        }

        $months = round($bank / ($costs / 3), 1);

        return $months >= 3 ? null : $this->risk('cash_left', $months < 1 ? 'high' : 'medium', $months < 1 ? 'Your cash covers less than one month' : "Your cash covers about {$months} months", 'If no money came in. You usually spend '.Rupees::format(intdiv(intdiv($costs, 3), 100) * 100).' a month.', $bank, 'See who owes you', '/invoices');
    }

    /**
     * @param  'high'|'medium'|'low'  $level
     * @return Risk
     */
    private function risk(string $id, string $level, string $title, string $detail, ?int $paise, string $button, string $path): array
    {
        return ['id' => $id, 'level' => $level, 'title' => $title, 'detail' => $detail, 'paise' => $paise, 'button' => $button, 'path' => $path];
    }
}
