<?php

declare(strict_types=1);

namespace App\Support\Files;

use App\Support\Company\CompanyContext;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A file that opens in Excel. Names and notes can never run as a formula. */
final readonly class CsvDownload
{
    public function __construct(private CompanyContext $context) {}

    /**
     * @param  list<string>  $headings
     * @param  callable(): iterable<list<string|int|float|null>>  $rows
     */
    public function send(string $name, array $headings, callable $rows): StreamedResponse
    {
        $companyId = $this->context->requireCompanyId();

        // The file is written after the request has closed the company, so it opens it again.
        return response()->streamDownload(fn () => $this->context->run($companyId, function () use ($headings, $rows): void {
            $file = fopen('php://output', 'w');

            if ($file === false) {
                return;
            }

            fwrite($file, "\xEF\xBB\xBF"); // Excel needs this to show names in Indian languages
            fputcsv($file, $headings, escape: '');

            foreach ($rows() as $row) {
                fputcsv($file, array_map(self::safe(...), $row), escape: '');
            }

            fclose($file);
        }), $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function safe(string|int|float|null $cell): string
    {
        $text = (string) $cell;

        return is_string($cell) && preg_match('/^[=+\-@\t\r]/', $text) === 1 && ! is_numeric($text) ? "'".$text : $text;
    }

    /** 1234.50, a plain number that Excel can add up */
    public static function rupees(int $paise): string
    {
        return ($paise < 0 ? '-' : '').intdiv(abs($paise), 100).sprintf('.%02d', abs($paise) % 100);
    }
}
