<?php

declare(strict_types=1);

namespace App\Modules\Salaries;

use App\Support\Files\Spreadsheet;

/** Reads names and the amounts paid from a salary sheet. */
final readonly class SalaryReader
{
    private const NAME = ['employeename', 'name', 'employee', 'staffname', 'nameofemployee', 'empname', 'beneficiaryname'];

    /** What reached the person comes first. Gross pay is never used. */
    private const PAID = ['netpay', 'netsalary', 'netpayable', 'netamount', 'takehome', 'amountpaid', 'nettakehome', 'net', 'amount', 'salary'];

    public function __construct(private Spreadsheet $sheet) {}

    /** @return list<array{name: string, paise: int}> empty when the columns are not found */
    public function read(string $file): array
    {
        $table = $this->sheet->table($file, 3_000);

        foreach (array_slice($table, 0, 40, true) as $place => $row) {
            $cells = array_map(fn (string $c): string => (string) preg_replace('/[^a-z]+/', '', strtolower($c)), $row);
            $name = $this->column($cells, self::NAME);
            $paid = $this->column($cells, self::PAID);

            if ($name !== null && $paid !== null) {
                return $this->rows(array_slice($table, $place + 1), $name, $paid);
            }
        }

        return [];
    }

    /**
     * @param  list<string>  $cells
     * @param  list<string>  $words
     */
    private function column(array $cells, array $words): ?int
    {
        foreach ($words as $word) {
            $at = array_search($word, $cells, true);

            if (is_int($at)) {
                return $at;
            }
        }

        return null;
    }

    /**
     * @param  list<list<string>>  $table
     * @return list<array{name: string, paise: int}>
     */
    private function rows(array $table, int $name, int $paid): array
    {
        $rows = [];

        foreach ($table as $row) {
            $who = trim($row[$name] ?? '');
            $amount = (string) preg_replace('/[₹,\s]|rs\.?|inr/iu', '', $row[$paid] ?? '');

            // The total line has no name, or says "Total".
            if ($who === '' || preg_match('/^(grand\s*)?(sub\s*)?total\b/i', $who) === 1 || preg_match('/^\d+(\.\d+)?$/', $amount) !== 1 || (float) $amount <= 0) {
                continue;
            }

            $rows[] = ['name' => mb_substr($who, 0, 120), 'paise' => (int) round((float) $amount * 100)];
        }

        return $rows;
    }
}
