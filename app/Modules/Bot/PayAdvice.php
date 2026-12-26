<?php

declare(strict_types=1);

namespace App\Modules\Bot;

use App\Modules\Approvals\Approvers;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\Payee;
use App\Modules\Expenses\Support\CashADay;
use App\Modules\Expenses\Support\TypedExpense;
use App\Support\India\FiscalYear;
use App\Support\Money\Rupees;

/**
 * What a good finance head says before money goes out. Fixed rules only, and only what matters for this payment.
 * It never helps to get round a limit.
 */
final readonly class PayAdvice
{
    private const BEFORE = '/\b(?:(?:i|we)\s+)?(?:need to|have to|want to|going to|about to|plan(?:ning)? to|must|should (?:i|we)|can (?:i|we)|shall (?:i|we)|how (?:do|should|can) (?:i|we)|will)\s+(?:pay|give|spend|transfer|send)\b|\b(?:dena|dene|deni|dene ko)\s+(?:hai|hain|he)\b/iu';

    private const NO_BILL = '/[,.]?\s*(?:\b(?:but|and|because|as)\s+)?(?:\b(?:he|she|they|it|shop|seller|vendor|person)\s+)?(?:\b(?:can\s?not|can\W?t|won\W?t|will not|does ?n\W?t|does not|do not|don\W?t|did not|did ?n\W?t|has no|have no|without|there is no|no|not giving|never gives?)\s+(?:\w+\s+){0,3}?(?:bills?|invoices?|receipts?)\b|\bbill\s+(?:nahi|nahin|nai|ledu|illa|illai)\b).*$/iu';

    private const SPLIT = '/\b(?:split|divide|break|separate|two|three|2|3)\b.*\b(?:bills?|vouchers?|payments?|parts|entries)\b/i';

    /** Tax may have to be cut from these. The lowest yearly limit of them is used, and the CA decides. */
    private const MAY_NEED_TDS = ['freelancers', 'consultants', 'legal', 'rent', 'commission', 'ca_fees'];

    private const TDS_FROM_PAISE = 2_000_000;

    public function __construct(private Approvers $approvers, private CurrentMember $member) {}

    public static function isBefore(string $text): bool
    {
        return preg_match(self::BEFORE, $text) === 1;
    }

    public static function hasNoBill(string $text): bool
    {
        return preg_match(self::NO_BILL, $text) === 1;
    }

    public static function isSplit(string $text): bool
    {
        return preg_match(self::SPLIT, $text) === 1;
    }

    /** The words without "I need to pay" and "he cannot give a bill", so that the name and the reason are clear. */
    public static function facts(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace([self::NO_BILL, self::BEFORE], ' ', $text)), ' ?.,');
    }

    public function split(): string
    {
        return "Please do not split one payment into two bills or vouchers. For tax, all cash paid to one person in a day is added up, so it does not help, and it looks wrong in an audit.\n\nDo this instead:\n• Pay the full amount by UPI or bank\n• Keep one voucher for the full amount, with the payment reference\n\nTwo entries are right only when you really bought two different things. Then open the expense and choose “Split this bill”.";
    }

    public function before(TypedExpense $plan, bool $hasNoBill, bool $wantsSplit = false): string
    {
        $amount = (int) $plan->amountPaise;
        $today = now('Asia/Kolkata')->toDateString();
        $payee = $plan->payee === null ? null : Payee::query()->where('match_name', Payee::matchName($plan->payee))->first();
        $category = $plan->categoryId === null ? null : Category::query()->find($plan->categoryId);
        $who = $plan->payee ?? 'this person';
        $cashToday = $payee === null ? 0 : CashADay::paid($payee->id, $today);
        $isTooMuchCash = $amount + $cashToday > CashADay::MOST_PAISE;
        $tips = [];

        if ($this->approvers->needsApproval($this->member->userId(), $amount)) {
            $tips[] = 'Get approval first. This is above your limit. Press “Save to pay later” and the owner is asked.';
        }

        $tips[] = $isTooMuchCash
            ? 'Pay by UPI or bank, not cash. '.($cashToday > 0 ? "With the cash {$who} already got today, this" : 'This').' is above ₹10,000 in a day, and cash above that is usually not allowed as an expense for tax.'
            : 'UPI or bank is better than cash, because the bank statement is then your proof.';

        if ($wantsSplit || ($isTooMuchCash && $hasNoBill)) {
            $tips[] = 'Do not split it into two bills or vouchers. All cash to one person in a day is added up, so it does not help, and it looks wrong in an audit.';
        }

        $tips[] = $hasNoBill
            ? "Ask {$who} for a signed note at least: name, phone, date, amount and what it is for. A photo is enough. Then I make one voucher for the full amount. If someone else sells the same with a bill, that is safer."
            : 'Ask for the bill before you pay. It is better proof than a voucher, and with a GST bill you may get the GST back.';

        $same = $payee === null ? null : Expense::query()->visible()->where('payee_id', $payee->id)->where('amount_paise', $amount)->whereNull('cancelled_at')->where('spent_on', '>=', now()->subDays(35)->toDateString())->latest('spent_on')->first();

        if ($same?->spent_on !== null) {
            $tips[] = "Check that it is not paid already: {$who} has the same amount on {$same->spent_on->format('j M')}.";
        } elseif ($payee === null && $plan->payee !== null && $amount >= CashADay::MOST_PAISE) {
            $tips[] = "{$who} is new here. Check the name that UPI shows before you send the money.";
        }

        if ($category !== null && in_array($category->code, self::MAY_NEED_TDS, true) && $amount + $this->paidThisYear($payee) > self::TDS_FROM_PAISE) {
            $tips[] = 'Tax (TDS) may have to be cut before you pay. Ask your CA first.';
        }

        $for = $category === null ? '' : ' for '.lcfirst($category->name);

        return 'Before you pay '.Rupees::format($amount).($plan->payee === null ? '' : " to {$plan->payee}")."{$for}:\n\n".implode("\n\n", array_map(fn (int $n, string $tip): string => ($n + 1).". {$tip}", array_keys($tips), $tips))."\n\nTell me when it is paid.";
    }

    private function paidThisYear(?Payee $payee): int
    {
        return $payee === null ? 0 : (int) Expense::query()->visible()->where('payee_id', $payee->id)->whereNull('cancelled_at')->where('spent_on', '>=', FiscalYear::of(now('Asia/Kolkata'))->first())->sum('amount_paise');
    }
}
