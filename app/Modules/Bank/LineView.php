<?php

declare(strict_types=1);

namespace App\Modules\Bank;

use App\Modules\Bank\Enums\Means;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\BankMatch;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\Receipt;
use App\Modules\StaffMoney\Models\Advance;
use App\Modules\StaffMoney\Models\Payback;
use App\Support\Company\CompanyContext;
use App\Support\Money\Money;
use Illuminate\Support\Str;

/** What the screens show for a bank line. */
final readonly class LineView
{
    public function __construct(private CurrentMember $member, private CompanyContext $context) {}

    /** @return array{id: string, dated: string, title: string, words: string, amountPaise: int|null, state: string, status: string, what: string|null, account: string} */
    public function line(BankLine $line): array
    {
        $hidden = $this->isHidden($line);

        return [
            'id' => $line->id,
            'dated' => $line->dated->format('j M Y'),
            'title' => $hidden ? 'Salary payment' : match (true) {
                // "Bank and card charges" says more than "Sms Alert Chgs".
                $line->sorted_by === 'rule' && $line->state === 'done' && $line->matches->isEmpty() => $line->category->name ?? $line->means?->label() ?? 'Bank line',
                $line->party === null => Str::limit($line->words, 60),
                default => Str::title($line->party),
            },
            'words' => $hidden ? 'Only people who can see salaries see this' : $line->words,
            'amountPaise' => $hidden ? null : $line->amount_paise,
            'state' => $line->state,
            'status' => match (true) {
                $line->state === 'done' => $line->matches->isNotEmpty() ? 'matched' : 'sorted',
                $line->maybe !== null => 'maybe',
                $line->isIn() => $line->means === Means::Sale ? 'invoice_missing' : 'what_is_it',
                $line->category_id !== null => 'bill_missing',
                default => 'what_is_it',
            },
            'what' => $line->category->name ?? $line->means?->label(),
            'account' => $line->account->name,
        ];
    }

    public function isHidden(BankLine $line): bool
    {
        return $line->category !== null && $line->category->is_private && ! $this->member->may(Ability::SeeSalaries);
    }

    /** @return array{title: string, note: string, href: string|null}|null the thing a line is, or may be, matched with */
    public function thing(string $type, string $id): ?array
    {
        $url = '/c/'.$this->context->requireCompanyId();

        switch ($type) {
            case 'Expense':
                $e = Expense::query()->with('payee', 'category')->find($id);

                return $e === null ? null : ['title' => ($e->payee->name ?? 'Bill').', '.Money::format((int) $e->amount_paise, 'INR'), 'note' => implode(', ', array_filter([$e->spent_on?->format('j M Y'), $e->category?->name, $e->bill_number === null ? null : "bill {$e->bill_number}"])), 'href' => "{$url}/expenses/{$id}"];
            case 'Invoice':
                $i = Invoice::query()->with('customer')->find($id);

                return $i === null ? null : ['title' => "{$i->number}, {$i->customer->name}", 'note' => Money::format($i->leftToPay(), $i->currency).' to come, dated '.$i->dated->format('j M Y'), 'href' => "{$url}/invoices/{$id}"];
            case 'Receipt':
                $r = Receipt::query()->with('invoice.customer')->find($id);

                return $r === null ? null : ['title' => "{$r->invoice->number}, {$r->invoice->customer->name}", 'note' => 'Payment of '.$r->dated->format('j M Y').($r->tds_paise > 0 ? ', TDS '.Money::format($r->tds_paise, 'INR') : ''), 'href' => "{$url}/invoices/{$r->invoice_id}"];
            case 'Payback':
                $p = Payback::query()->with('user')->find($id);

                return $p === null ? null : ['title' => "Pay-back to {$p->user->name}", 'note' => "Slip {$p->number}, ".$p->dated->format('j M Y'), 'href' => "{$url}/staff-money/{$p->user_id}"];
            case 'Advance':
                $a = Advance::query()->find($id);

                return $a === null ? null : ['title' => 'Staff advance', 'note' => $a->dated->format('j M Y'), 'href' => "{$url}/staff-money/{$a->user_id}"];
            default: // BankLine, Refund
                $l = BankLine::query()->with('account')->find($id);

                return $l === null ? null : ['title' => ($l->party === null ? 'Bank line' : Str::title($l->party)).', '.Money::format($l->amount_paise, 'INR'), 'note' => $l->account->name.', '.$l->dated->format('j M Y'), 'href' => "{$url}/bank/lines/{$id}"];
        }
    }

    /** @return list<array{title: string, note: string, href: string|null}> */
    public function matched(BankLine $line): array
    {
        return array_values(array_filter($line->matches->map(fn (BankMatch $m): ?array => $this->thing($m->subject_type, $m->subject_id))->all()));
    }
}
