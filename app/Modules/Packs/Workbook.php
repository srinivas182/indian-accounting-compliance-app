<?php

declare(strict_types=1);

namespace App\Modules\Packs;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** A simple Excel file: one sheet for each list, with real numbers and dates. Text can never run as a formula. */
final class Workbook
{
    private Spreadsheet $book;

    private int $sheets = 0;

    public function __construct()
    {
        $this->book = new Spreadsheet;
    }

    /**
     * Kinds: "text", "date" (Y-m-d), "money" (paise), "number", "file" (a path inside the ZIP, becomes a link).
     *
     * @param  array<string, string>  $columns  heading => kind
     * @param  iterable<list<string|int|null>>  $rows
     */
    public function sheet(string $name, array $columns, iterable $rows): void
    {
        $sheet = $this->sheets === 0 ? $this->book->getActiveSheet() : $this->book->createSheet();
        $this->sheets++;
        $sheet->setTitle(mb_substr($name, 0, 31));
        $kinds = array_values($columns);
        $last = Coordinate::stringFromColumnIndex(count($columns));

        foreach (array_keys($columns) as $at => $heading) {
            $letter = Coordinate::stringFromColumnIndex($at + 1);
            $sheet->setCellValueExplicit("{$letter}1", $heading, DataType::TYPE_STRING);
            $sheet->getColumnDimension($letter)->setWidth(match ($kinds[$at]) {
                'date' => 13, 'money' => 15, 'number' => 11, default => max(16, min(34, mb_strlen($heading) + 6)),
            });
        }

        $row = 1;

        foreach ($rows as $cells) {
            $row++;

            foreach ($cells as $at => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($at + 1).$row);

                match ($kinds[$at]) {
                    'money' => $cell->setValueExplicit((int) $value / 100, DataType::TYPE_NUMERIC),
                    'number' => $cell->setValueExplicit((int) $value, DataType::TYPE_NUMERIC),
                    'date' => $cell->setValueExplicit(Date::stringToExcel((string) $value) ?: 0, DataType::TYPE_NUMERIC),
                    default => $cell->setValueExplicit((string) $value, DataType::TYPE_STRING),
                };

                if ($kinds[$at] === 'file') {
                    $cell->getHyperlink()->setUrl(str_replace(' ', '%20', (string) $value));
                    $cell->getStyle()->getFont()->setUnderline(true)->getColor()->setRGB('1737B5');
                }
            }
        }

        foreach ($kinds as $at => $kind) {
            $letter = Coordinate::stringFromColumnIndex($at + 1);
            $format = match ($kind) {
                'money' => '#,##,##0.00', 'date' => 'dd-mmm-yyyy', default => null,
            };
            $format === null || $sheet->getStyle("{$letter}2:{$letter}".max(2, $row))->getNumberFormat()->setFormatCode($format);
        }

        $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$last}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E8EDFF');
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$last}".max(1, $row));
    }

    public function save(string $file): void
    {
        $this->book->setActiveSheetIndex(0);
        (new Xlsx($this->book))->save($file);
        $this->book->disconnectWorksheets();
    }
}
