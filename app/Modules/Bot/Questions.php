<?php

declare(strict_types=1);

namespace App\Modules\Bot;

use App\Modules\Approvals\Approvers;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\MoneyAccount;
use App\Modules\Bank\Models\Statement;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Dashboard\Profit;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\Payee;
use App\Modules\Expenses\Support\CategoryGuesser;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Support\Receivables;
use App\Modules\StaffMoney\Balance;
use App\Support\Money\Money;
use App\Support\Money\Rupees;
use Carbon\CarbonImmutable;

/**
 * Answers questions about money. Fixed rules find the subject, and the database gives the number.
 * Each subject checks what this person may see, before anything is read.
 */
final readonly class Questions
{
    /** @var array<string, array{0: string, 1: list<Ability>, 2: string}> subject => words, who may ask (any of these), example */
    public const SUBJECTS = [
        'approvals' => ['/\b(approv\w*|waiting for me|to decide)\b/i', [], 'What waits for approval?'],
        'my_money' => ['/\b(pay(ing)? me back|paid back|owe me|my (money|claims?|balance|advance|expenses?)|do i (owe|get)|reimburse\w*)\b/i', [Ability::AddExpenses], 'What does the company owe me?'],
        'to_pay' => ['/\b(to pay|need to pay|bills? due|unpaid bills?|have to pay|payable\w*|we owe)\b/i', [Ability::PayPeople], 'What do we have to pay?'],
        'to_get' => ['/\b(owes?|owed|to receive|to get|receivable\w*|unpaid invoices?|pending payments?|customers? (still )?(due|pay))\b/i', [Ability::SeeInvoices], 'Who owes us money?'],
        'missing' => ['/\b(missing|not matched|unmatched|need(s)? (a )?bill|without (a )?bill|to fix)\b/i', [Ability::MatchBank], 'What is missing?'],
        'balance' => ['/\b(bank|balance|cash in hand|how much (money )?do we have)\b/i', [Ability::SeeProfit], 'How much is in the bank?'],
        'billed' => ['/\b(invoiced?|billed|sales?|turnover)\b/i', [Ability::SeeInvoices], 'How much did we invoice this month?'],
        'profit' => ['/\b(profits?|loss|earn(ed|ing)?s?|doing)\b/i', [Ability::SeeProfit], 'Did we make a profit?'],
        'spent' => ['/\b(spen[dt]\w*|expenses?|pay|paid|costs?|money out|go(es|ne)?|how much)\b/i', [Ability::AddExpenses, Ability::SeeAllExpenses], 'How much did we spend this month?'],
    ];

    public function __construct(private CurrentMember $member, private Approvers $approvers, private CategoryGuesser $guesser, private Profit $profit) {}

    /** The subject of a question, or null. */
    public function subject(string $text): ?string
    {
        foreach (self::SUBJECTS as $subject => [$words]) {
            if (preg_match($words, $text) === 1) {
                return $subject;
            }
        }

        return null;
    }

    public function mayAsk(string $subject): bool
    {
        if ($subject === 'approvals') {
            return $this->member->may(Ability::PayPeople);
        }

        foreach (self::SUBJECTS[$subject][1] ?? [] as $ability) {
            if ($this->member->may($ability)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{id: string, title: string, subject: string}> questions this person can ask */
    public function examples(int $most = 4): array
    {
        $order = ['profit', 'to_get', 'to_pay', 'missing', 'my_money', 'spent', 'approvals', 'balance'];
        $can = array_values(array_filter($order, $this->mayAsk(...)));

        return array_map(fn (string $s): array => ['id' => "ask:{$s}", 'title' => self::SUBJECTS[$s][2], 'subject' => $s], array_slice($can, 0, $most));
    }

    public function answer(string $subject, string $text): Reply
    {
        if (! $this->mayAsk($subject)) {
            return new Reply('That is not open to you. Ask the owner of your company if you need it.');
        }

        return match ($subject) {
            'approvals' => $this->approvals(),
            'my_money' => $this->myMoney(),
            'to_pay' => $this->toPay(),
            'to_get' => $this->toGet(),
            'missing' => $this->missing(),
            'balance' => $this->balance(),
            'billed' => $this->billed(Period::in($text)),
            'profit' => $this->profit(Period::in($text)),
            default => $this->spent($text, Period::in($text)),
        };
    }

    private function approvals(): Reply
    {
        $waiting = Expense::query()->visible()->where('status', ExpenseStatus::Waiting)->whereNull('cancelled_at')->with('payee', 'adder')->oldest('asked_at')->limit(50)->get()
            ->filter(fn (Expense $e): bool => $this->approvers->may($this->member->get(), $e))->values();
        $first = $waiting->first();

        if ($first === null) {
            return new Reply('Nothing waits for your approval.');
        }

        $count = $waiting->count();
        $more = $count > 1 ? "\n\n".($count - 1).' more after this.' : '';

        return new Reply("{$first->adder->name} asks for ".Rupees::format((int) $first->amount_paise).", paid to {$first->payee?->name}.".($first->purpose === null ? '' : "\n{$first->purpose}").$more, Choices::approve($first), $this->url('/approvals'), 'See all approvals');
    }

    private function myMoney(): Reply
    {
        $balance = Balance::of($this->member->userId());
        $due = $balance->duePaise();
        $waiting = (int) Expense::query()->where('added_by', $this->member->userId())->where('paid_from', PaidFrom::Own)->where('status', ExpenseStatus::Waiting)->whereNull('cancelled_at')->sum('amount_paise');

        return new Reply(match (true) {
            $due > 0 => 'The company owes you '.Rupees::format($due).'.',
            $due < 0 => 'You hold '.Rupees::format(-$due).' of the company\'s money.',
            default => 'All is settled. Nobody owes anything.',
        }.($waiting > 0 ? "\n".Rupees::format($waiting).' more waits for approval.' : ''), url: $this->url('/staff-money'), urlLabel: 'See each entry');
    }

    private function toPay(): Reply
    {
        $bills = Expense::query()->visible()->with('payee')->where('paid_from', PaidFrom::NotPaid)->where('status', ExpenseStatus::Approved)->whereNull('cancelled_at')->orderByRaw('coalesce(due_on, spent_on + 30)')->get();

        return $this->list($bills->map(fn (Expense $e): array => [(string) $e->payee?->name, (int) $e->amount_paise, $e->due_on === null ? '' : ', by '.$e->due_on->format('j M')])->all(), 'No bills wait for payment.', 'to pay', '/to-pay', 'See all bills to pay');
    }

    private function toGet(): Reply
    {
        $rows = array_map(fn (array $o): array => [
            $o['invoice']->customer->name, $o['leftPaise'],
            ($o['lateDays'] > 0 ? ", {$o['lateDays']} days late" : '').($o['invoice']->currency === 'INR' ? '' : ' ('.Money::format($o['left'], $o['invoice']->currency).')'),
        ], Receivables::open());

        return $this->list($rows, 'No customer owes you anything.', 'to come', '/invoices', 'See invoices');
    }

    private function missing(): Reply
    {
        $open = BankLine::query()->open();
        $count = $open->count();
        $drafts = Expense::query()->visible()->where('status', ExpenseStatus::Draft)->whereNull('cancelled_at')->count();

        if ($count + $drafts === 0) {
            return new Reply('Nothing is missing. Well done.');
        }

        return new Reply(implode("\n", array_filter([
            $count === 0 ? null : "{$count} bank ".($count === 1 ? 'line needs' : 'lines need').' a bill or an answer.',
            $drafts === 0 ? null : "{$drafts} ".($drafts === 1 ? 'bill is' : 'bills are').' not finished.',
        ])), url: $this->url($count === 0 ? '/bills' : '/bank'), urlLabel: 'Go one by one');
    }

    private function balance(): Reply
    {
        $rows = [];

        foreach (MoneyAccount::query()->orderBy('name')->get() as $account) {
            $last = Statement::query()->where('account_id', $account->id)->where('status', 'added')->orderByDesc('to_day')->first();

            if ($last?->closing_paise !== null) {
                $rows[] = $account->isCard() ? "{$account->name}: you owe ".Rupees::format(abs($last->closing_paise)) : "{$account->name}: ".Rupees::format($last->closing_paise);
                $rows[] = "  on {$last->to_day?->format('j M Y')}";
            }
        }

        return $rows === [] ? new Reply('Add a bank statement first. Then I can tell you.', url: $this->url('/bank'), urlLabel: 'Add a statement') : new Reply(implode("\n", $rows)."\n\nThis is from the last statement you added.", url: $this->url('/bank'), urlLabel: 'See bank and cards');
    }

    private function billed(Period $when): Reply
    {
        $sum = (int) Invoice::query()->final()->whereBetween('dated', $when->days())->selectRaw("coalesce(sum(case kind when 'credit_note' then -total_inr_paise else total_inr_paise end), 0) as sum")->toBase()->value('sum');

        return new Reply('You invoiced '.Rupees::format($sum)." {$when->name}, with GST.", url: $this->url('/invoices'), urlLabel: 'See invoices');
    }

    private function profit(Period $when): Reply
    {
        [$from, $to] = array_map(CarbonImmutable::parse(...), $when->days());
        $result = $this->profit->of($from, $to);
        $word = $result['profit'] < 0 ? 'Estimated loss' : 'Estimated profit';

        return new Reply("{$word} {$when->name}: ".Rupees::format(abs($result['profit'])).".\n\nInvoiced: ".Rupees::format($result['income'])."\nCosts: ".Rupees::format($result['cost']), url: $this->url('/profit?period='.$when->month()), urlLabel: 'See how it was made');
    }

    /** In total, for one category, or for one shop, whichever the question names. */
    private function spent(string $text, Period $when): Reply
    {
        $payee = $this->payee($text);
        $code = $payee === null ? $this->guesser->code($text) : null;
        $category = $code === null ? null : Category::query()->where('code', $code)->when(! $this->member->may(Ability::SeeSalaries), fn ($q) => $q->where('is_private', false))->first();
        $query = Expense::query()->visible()->counted()->whereBetween('spent_on', $when->days())
            ->when($payee, fn ($q) => $q->where('payee_id', $payee?->id))->when($category, fn ($q) => $q->where('category_id', $category?->id));
        $sum = (int) (clone $query)->sum('amount_paise');
        $on = match (true) {
            $payee !== null => " at {$payee->name}", $category !== null => ' on '.lcfirst($category->name), default => '',
        };
        $who = $this->member->may(Ability::SeeAllExpenses) ? 'The company spent' : 'You spent';
        $lines = [$who.' '.Rupees::format($sum)."{$on} {$when->name}."];

        if ($sum > 0 && $on === '') {
            foreach ((clone $query)->selectRaw('category_id, sum(amount_paise) as sum')->groupBy('category_id')->orderByDesc('sum')->limit(3)->toBase()->get() as $row) {
                $lines[] = Category::query()->whereKey($row->category_id)->value('name').': '.Rupees::format((int) $row->sum);
            }
        }

        return new Reply(implode("\n", $lines), url: $this->url('/expenses?month='.$when->month()), urlLabel: 'See each expense');
    }

    /** Staff can only name shops they paid themselves, so a name is never confirmed to them. */
    private function payee(string $text): ?Payee
    {
        if (preg_match('/\b(?:at|to|with)\s+([\pL\pN][\pL\pN .&-]{2,60}?)(?:\s+(?:in|this|last|during|since|so)\b.*)?\??$/iu', trim($text), $m) !== 1) {
            return null;
        }

        return Payee::query()->where('match_name', Payee::matchName($m[1]))->whereIn('id', Expense::query()->visible()->select('payee_id'))->first();
    }

    /** @param array<array-key, array{0: string, 1: int, 2: string}> $rows */
    private function list(array $rows, string $none, string $what, string $path, string $label): Reply
    {
        if ($rows === []) {
            return new Reply($none);
        }

        $lines = [Rupees::format(array_sum(array_column($rows, 1)))." {$what}.", ''];

        foreach (array_slice($rows, 0, 5) as [$name, $paise, $more]) {
            $lines[] = "{$name}: ".Rupees::format($paise).$more;
        }

        if (count($rows) > 5) {
            $lines[] = 'and '.(count($rows) - 5).' more';
        }

        return new Reply(implode("\n", $lines), url: $this->url($path), urlLabel: $label);
    }

    private function url(string $path): string
    {
        return url('/c/'.$this->member->get()->company_id.$path);
    }
}
