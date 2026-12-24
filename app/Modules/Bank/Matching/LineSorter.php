<?php

declare(strict_types=1);

namespace App\Modules\Bank\Matching;

use App\Modules\Bank\Enums\Means;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\PartyMemory;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Payee;
use App\Modules\Expenses\Support\CategoryGuesser;

/**
 * Says what a line is: first from what people chose before, then from fixed words. No AI.
 * What is not clear stays open for a person.
 */
final class LineSorter
{
    /** These need no bill: the bank line, a challan or the salary sheet is the proof. */
    private const NO_BILL = ['bank_charges', 'interest', 'gst', 'tds', 'other_taxes', 'pf_esi', 'salaries', 'bonus', 'own_transfer', 'card_payment', 'loan', 'deposit', 'owner_money', 'refund'];

    /** @var list<array{0: string, 1: Means, 2: string|null}> pattern, meaning, category code. The first that fits wins. */
    private const OUT = [
        ['/\b(gst|cgst|sgst|igst)\b.*\b(pmt|payment|challan|cbic)\b|\bcbic\b|\bgstin?\s*(pmt|payment)\b/i', Means::Tax, 'gst'],
        ['/\b(tds|tin\s*2?\.?0?|itns|cbdt|direct\s*tax|income\s*tax|advance\s*tax)\b/i', Means::Tax, 'tds'],
        ['/\b(epfo|epf|esic|provident)\b/i', Means::Cost, 'pf_esi'],
        ['/\b(salary|salaries|sal\s+for|payroll|wages)\b/i', Means::Cost, 'salaries'],
        ['/\b(credit\s*card\s*(payment|pmt|bill)|cc\s*(payment|pmt|bill)|card\s*payment|autopay\s*cc|cred\s*club|billdesk.*card)\b/i', Means::Transfer, 'card_payment'],
        ['/\b(chrg|chrgs|chg|chgs|charge|charges|sms\s*alert|annual\s*fee|amb\s*non|min\s*bal|commission\s*on|imps\s*fee|neft\s*fee|markup)\b/i', Means::Cost, 'bank_charges'],
        ['/\b(int\.?\s*coll|interest\s*(paid|debit|charged)|od\s*interest)\b/i', Means::Cost, 'interest'],
        ['/\b(emi|loan)\b/i', Means::Loan, 'loan'],
        ['/\b(self|own\s*(a\/?c|account)|sweep|fd\s*booked|fixed\s*deposit)\b/i', Means::Transfer, 'own_transfer'],
    ];

    /** @var list<array{0: string, 1: Means}> */
    private const IN = [
        ['/\b(refund|reversal|reversed|rev|cashback|chargeback)\b/i', Means::Refund],
        ['/\b(int\.?\s*(pd|paid|credit|cr)|interest|credit\s*interest)\b/i', Means::Interest],
        ['/\b(payment\s*(received|recd|credited)|thank\s*you|card\s*payment|autopay|bbps\s*payment|cc\s*payment)\b/i', Means::Transfer],
        ['/\b(self|own\s*(a\/?c|account)|sweep|fd\s*(closure|closed|matured)|fd\s*prem)\b/i', Means::Transfer],
        ['/\b(loan\s*disb|disbursal|disbursement)\b/i', Means::Loan],
    ];

    /** @var array<string, string|null> code => id */
    private array $ids = [];

    public function __construct(private readonly CategoryGuesser $guesser) {}

    /** Fills in what the line means. It does not save. */
    public function sort(BankLine $line): void
    {
        $line->party ??= BankWords::party($line->words);
        $memory = $line->party === null ? null : PartyMemory::query()->where('party', $line->party)->where('money_in', $line->isIn())->first();

        if ($memory !== null) {
            $line->fill(['means' => $memory->means, 'category_id' => $memory->category_id, 'sorted_by' => 'memory']);

            return;
        }

        foreach ($line->isIn() ? self::IN : self::OUT as $rule) {
            if (preg_match($rule[0], $line->words) === 1) {
                $line->fill(['means' => $rule[1], 'category_id' => isset($rule[2]) ? $this->id($rule[2]) : null, 'sorted_by' => 'rule']);

                return;
            }
        }

        if ($line->isIn()) {
            return;
        }

        // A shop the company paid before, or a word that names a category.
        $payee = $line->party === null ? null : Payee::query()->whereNotNull('category_id')->where('match_name', Payee::matchName($line->party))->first();
        $code = $payee === null ? $this->guesser->code($line->words) : null;
        $categoryId = $payee->category_id ?? ($code === null ? null : $this->id($code));

        if ($categoryId !== null) {
            $kind = Category::query()->whereKey($categoryId)->value('kind');
            $line->fill(['means' => $kind === 'transfer' ? Means::Transfer : Means::Cost, 'category_id' => $categoryId, 'sorted_by' => $payee === null ? 'rule' : 'memory']);
        }
    }

    /** True when no person has to do anything with this line. */
    public function needsNothing(BankLine $line): bool
    {
        if ($line->means === null) {
            return false;
        }

        if ($line->isIn()) {
            // A sale needs an invoice. A refund needs the payment it belongs to.
            return in_array($line->means, [Means::Interest, Means::Transfer, Means::Loan, Means::Owner, Means::OtherIncome], true);
        }

        $code = $line->category_id === null ? null : Category::query()->whereKey($line->category_id)->value('code');

        return $line->means !== Means::Cost || in_array($code, self::NO_BILL, true);
    }

    private function id(string $code): ?string
    {
        return $this->ids[$code] ??= Category::query()->where('code', $code)->first()?->id;
    }
}
