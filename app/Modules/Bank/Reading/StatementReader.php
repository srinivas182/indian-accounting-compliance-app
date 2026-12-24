<?php

declare(strict_types=1);

namespace App\Modules\Bank\Reading;

use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

/**
 * Reads Excel and CSV statements of any bank. It finds the heading row by its words,
 * so a new bank usually needs no new code. When the words are not known, a person points at the columns once.
 */
final class StatementReader
{
    public const MOST_ROWS = 20_000;

    /** Words that banks use for each column, in small letters. */
    private const HEADINGS = [
        'date' => ['txn date', 'transaction date', 'tran date', 'trans date', 'date', 'posting date', 'post date', 'txn posted date', 'date & time'],
        'words' => ['narration', 'description', 'particulars', 'transaction remarks', 'remarks', 'transaction details', 'details', 'transaction particulars', 'transaction description'],
        'reference' => ['chq./ref.no.', 'chq/ref no', 'cheque number', 'ref no./cheque no.', 'chq no', 'cheque no', 'reference no', 'ref no', 'reference', 'instrument id', 'cheque/reference no', 'utr'],
        'out' => ['withdrawal amt.', 'withdrawal amount (inr )', 'withdrawal amount', 'withdrawal', 'withdrawals', 'debit', 'debit amount', 'dr amount', 'dr', 'debits', 'paid out', 'withdrawal (dr)', 'debit(inr)'],
        'in' => ['deposit amt.', 'deposit amount (inr )', 'deposit amount', 'deposit', 'deposits', 'credit', 'credit amount', 'cr amount', 'cr', 'credits', 'paid in', 'deposit (cr)', 'credit(inr)'],
        'amount' => ['amount', 'transaction amount', 'amount (inr)', 'amount(inr)', 'amt', 'amount (in rs.)', 'amount (rs.)'],
        'sign' => ['dr/cr', 'cr/dr', 'type', 'debit/credit', 'dr / cr', 'transaction type', 'cr/dr indicator'],
        'balance' => ['closing balance', 'balance', 'balance (inr )', 'available balance', 'running balance', 'balance(inr)', 'balance amount', 'available balance(inr)'],
    ];

    /** @param array<string, int|null>|null $columns chosen by hand, or remembered from the last file */
    public function read(string $file, bool $isCard = false, ?array $columns = null): ReadStatement
    {
        try {
            $table = $this->table($file);
        } catch (Throwable) {
            return new ReadStatement([], ['We could not open this file. Download the statement from your bank as Excel or CSV, without a password.'], [], [], null);
        }

        $sample = array_slice(array_values(array_filter($table, fn (array $row): bool => count(array_filter($row, fn (string $c): bool => $c !== '')) >= 3)), 0, 8);
        [$start, $found] = $this->headings($table);

        if ($found === null && $columns !== null && isset($columns['date'])) {
            [$start, $found] = [-1, $columns];
        }

        if ($found === null) {
            return new ReadStatement([], ['We do not know this layout yet. Show us which column is which. We remember it for next time.'], [], $sample, null);
        }

        $rows = $this->rows(array_slice($table, $start + 1), $found, $isCard);

        if ($rows === []) {
            return new ReadStatement([], ['We found no payments in this file.'], $found, $sample, null);
        }

        // Some banks put the newest first.
        if ($this->isNewestFirst($rows)) {
            $rows = array_reverse($rows);
        }

        [$balances, $problems] = $this->check($rows);

        return new ReadStatement($rows, $problems, $found, $sample, $balances);
    }

    /** @return list<list<string>> every cell as text */
    private function table(string $file): array
    {
        $type = IOFactory::identify($file, ['Xlsx', 'Xls', 'Html', 'Csv']);
        $reader = IOFactory::createReader($type);
        $reader->setReadDataOnly(false); // Needed to know which numbers are dates
        $reader->setReadEmptyCells(false);

        if ($reader instanceof Csv) {
            $reader->setInputEncoding(Csv::guessEncoding($file));
            $reader->setReadDataOnly(true);
        }

        $sheet = $reader->load($file)->getSheet(0);
        $table = [];

        foreach ($sheet->getRowIterator(1, min($sheet->getHighestRow(), self::MOST_ROWS)) as $row) {
            $cells = [];

            foreach ($row->getCellIterator('A', min($sheet->getHighestColumn(), 'Z')) as $cell) {
                $cells[] = $this->text($cell);
            }

            $table[] = $cells;
        }

        return $table;
    }

    private function text(Cell $cell): string
    {
        // A formula in a file from outside is never worked out.
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();

        if (is_numeric($value) && ! is_string($value) && Date::isDateTime($cell)) {
            return Date::excelToDateTimeObject((float) $value)->format('d/m/Y');
        }

        if (is_float($value)) {
            return rtrim(rtrim(sprintf('%.4F', $value), '0'), '.');
        }

        return is_scalar($value) || $value instanceof \Stringable ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : '';
    }

    /** "Withdrawal Amount (INR )" and "Withdrawal Amount(INR)" are the same heading. */
    private static function plain(string $heading): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', mb_strtolower($heading));
    }

    /**
     * @param  list<list<string>>  $table
     * @return array{0: int, 1: array<string, int|null>|null}
     */
    private function headings(array $table): array
    {
        foreach (array_slice($table, 0, 60, true) as $place => $row) {
            $columns = array_fill_keys(array_keys(self::HEADINGS), null);
            $cells = array_map(self::plain(...), $row);

            foreach (self::HEADINGS as $name => $words) {
                foreach ($words as $word) {
                    $at = array_search(self::plain($word), $cells, true);

                    if (is_int($at) && ! in_array($at, $columns, true)) {
                        $columns[$name] = $at;
                        break;
                    }
                }
            }

            $hasMoney = ($columns['out'] !== null && $columns['in'] !== null) || $columns['amount'] !== null;

            if ($columns['date'] !== null && $columns['words'] !== null && $hasMoney) {
                return [$place, $columns];
            }
        }

        return [0, null];
    }

    /**
     * @param  list<list<string>>  $table
     * @param  array<string, int|null>  $columns
     * @return list<StatementRow>
     */
    private function rows(array $table, array $columns, bool $isCard): array
    {
        $rows = [];
        $cell = fn (array $row, string $name): string => ($columns[$name] ?? null) === null ? '' : (string) ($row[$columns[$name]] ?? '');

        foreach ($table as $row) {
            $date = $this->date($cell($row, 'date'));
            $words = $cell($row, 'words');

            // Long words often go on in the next row, which has no date and no amount.
            if ($date === null) {
                if ($rows !== [] && $words !== '' && $cell($row, 'date') === '' && $this->amount($row, $columns, $isCard) === 0) {
                    $last = array_pop($rows);
                    $rows[] = new StatementRow($last->dated, mb_substr($last->words.' '.$words, 0, 500), $last->reference, $last->amountPaise, $last->balancePaise);
                }

                continue;
            }

            $amount = $this->amount($row, $columns, $isCard);

            if ($amount === 0) {
                continue; // An "opening balance" row
            }

            $reference = trim($cell($row, 'reference'), " 0-'");
            $balance = $this->paise($cell($row, 'balance'));
            $rows[] = new StatementRow($date, mb_substr($words === '' ? 'No details from the bank' : $words, 0, 500), $reference === '' ? null : mb_substr($cell($row, 'reference'), 0, 80), $amount, $balance);
        }

        return $rows;
    }

    /**
     * @param  list<string>  $row
     * @param  array<string, int|null>  $columns
     */
    private function amount(array $row, array $columns, bool $isCard): int
    {
        $cell = fn (string $name): string => ($columns[$name] ?? null) === null ? '' : ($row[$columns[$name]] ?? '');

        if (($columns['out'] ?? null) !== null && ($columns['in'] ?? null) !== null) {
            return abs($this->paise($cell('in')) ?? 0) - abs($this->paise($cell('out')) ?? 0);
        }

        $typed = $cell('amount');
        $size = $this->paise($typed) ?? 0;
        $sign = mb_strtolower($cell('sign').' '.$typed);

        return match (true) {
            preg_match('/\b(cr|credit|c)\b|\dcr\b/', $sign) === 1 => abs($size),
            preg_match('/\b(dr|debit|d)\b|\ddr\b/', $sign) === 1 => -abs($size),
            // A card statement lists purchases as plain amounts, and payments with CR or a minus.
            $isCard => -$size,
            default => $size,
        };
    }

    private function paise(string $typed): ?int
    {
        $isMinus = preg_match('/^\s*[-−(]/u', $typed) === 1 || preg_match('/\ddr\b|\d\s+dr\b/i', $typed) === 1;
        $clean = (string) preg_replace('/[^\d.]/', '', (string) preg_replace('/\b(rs\.?|inr|cr|dr)\b|(?<=\d)(cr|dr)\b/i', '', $typed));

        if (preg_match('/^\d{1,13}(\.\d{1,4})?$|^\.\d{1,4}$/', $clean) !== 1) {
            return null;
        }

        [$whole, $part] = array_pad(explode('.', $clean), 2, '');
        $paise = (int) $whole * 100 + (int) round((int) str_pad(substr($part, 0, 4), 4, '0') / 100);

        return $isMinus ? -$paise : $paise;
    }

    private function date(string $typed): ?string
    {
        $typed = trim(explode(' ', str_replace(['.', '-'], '/', trim($typed)))[0] !== '' && preg_match('/^\d{1,2}\/\d{1,2}\/\d{2,4}/', str_replace(['.', '-'], '/', trim($typed))) === 1
            ? explode(' ', str_replace(['.', '-'], '/', trim($typed)))[0] : $typed);

        $try = match (true) {
            preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4}|\d{2})$/', $typed, $m) === 1 => [sprintf('%02d/%02d/%s', $m[1], $m[2], strlen($m[3]) === 2 ? '20'.$m[3] : $m[3]), '!d/m/Y'],
            preg_match('/^(20\d{2})[\/\-](\d{2})[\/\-](\d{2})/', $typed, $m) === 1 => ["{$m[1]}-{$m[2]}-{$m[3]}", '!Y-m-d'],
            preg_match('/^(\d{1,2})[\s\/\-]*([A-Za-z]{3})[a-z]*[\s\/\-,]*(\d{4}|\d{2})\b/', $typed, $m) === 1 => [sprintf('%02d-%s-%s', $m[1], ucfirst(strtolower($m[2])), strlen($m[3]) === 2 ? '20'.$m[3] : $m[3]), '!d-M-Y'],
            default => null,
        };

        if ($try === null) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat($try[1], $try[0]);
        } catch (Throwable) {
            return null;
        }

        return $date !== null && $date->format(ltrim($try[1], '!')) === $try[0] ? $date->toDateString() : null;
    }

    /** @param list<StatementRow> $rows */
    private function isNewestFirst(array $rows): bool
    {
        $first = $rows[0];
        $last = $rows[count($rows) - 1];

        if ($first->dated !== $last->dated) {
            return $first->dated > $last->dated;
        }

        // All on one day: the balance tells the order.
        return isset($rows[1]) && $rows[0]->balancePaise !== null && $rows[1]->balancePaise !== null
            && $rows[0]->balancePaise + $rows[1]->amountPaise !== $rows[1]->balancePaise
            && $rows[1]->balancePaise + $rows[0]->amountPaise === $rows[0]->balancePaise;
    }

    /**
     * Each balance must be the one before plus the amount. This finds a missing or changed line.
     *
     * @param  list<StatementRow>  $rows
     * @return array{0: bool|null, 1: list<string>}
     */
    private function check(array $rows): array
    {
        $before = null;
        $problems = [];
        $checked = 0;

        foreach ($rows as $row) {
            if ($row->balancePaise === null) {
                $before = null;

                continue;
            }

            if ($before !== null) {
                $checked++;

                if ($before + $row->amountPaise !== $row->balancePaise && count($problems) < 3) {
                    $day = CarbonImmutable::parse($row->dated)->format('j F');
                    $problems[] = "The balance does not add up on {$day}, at \"".mb_substr($row->words, 0, 60).'". A line may be missing or changed.';
                }
            }

            $before = $row->balancePaise;
        }

        return [$checked === 0 ? null : $problems === [], $problems];
    }
}
