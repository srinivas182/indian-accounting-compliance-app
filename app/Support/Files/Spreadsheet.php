<?php

declare(strict_types=1);

namespace App\Support\Files;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/** Opens Excel, old Excel, CSV, and web tables that banks call Excel. Everything comes out as text. */
final class Spreadsheet
{
    /** @return list<list<string>> */
    public function table(string $file, int $mostRows): array
    {
        $reader = IOFactory::createReader(IOFactory::identify($file, ['Xlsx', 'Xls', 'Html', 'Csv']));
        $reader->setReadEmptyCells(false);

        if ($reader instanceof Csv) {
            $reader->setInputEncoding(Csv::guessEncoding($file));
        }

        $sheet = $reader->load($file)->getSheet(0);
        $table = [];

        foreach ($sheet->getRowIterator(1, min($sheet->getHighestRow(), $mostRows)) as $row) {
            $cells = [];

            foreach ($row->getCellIterator('A', $this->lastColumn($sheet->getHighestColumn())) as $cell) {
                $cells[] = $this->text($cell);
            }

            $table[] = $cells;
        }

        return $table;
    }

    /** At most 60 columns. "AB" comes after "Z", which a plain comparison gets wrong. */
    private function lastColumn(string $highest): string
    {
        return strlen($highest) > 2 || (strlen($highest) === 2 && $highest > 'BH') ? 'BH' : $highest;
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
}
