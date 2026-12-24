<?php

declare(strict_types=1);

namespace App\Modules\Documents\Actions;

use App\Modules\Documents\Models\Document;
use App\Support\Company\CompanyContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

final readonly class StoreDocument
{
    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    public function __construct(private CompanyContext $context) {}

    public function upload(UploadedFile $file): Document
    {
        return $this->bytes((string) $file->get(), $file->getClientOriginalName());
    }

    /** Excel and CSV from a bank. They are only read, never shown in the browser. */
    public function statement(UploadedFile $file): Document
    {
        $bytes = (string) $file->get();
        $ending = strtolower($file->getClientOriginalExtension());

        if (str_starts_with($bytes, '%PDF')) {
            throw new RuntimeException('We cannot read PDF statements yet. Download it from your bank as Excel or CSV.');
        }

        $isZip = str_starts_with($bytes, "PK\x03\x04");
        $isOldExcel = str_starts_with($bytes, "\xD0\xCF\x11\xE0");
        $isText = ! $isZip && ! $isOldExcel && ! str_contains(substr($bytes, 0, 4000), "\0");

        if (! in_array($ending, ['csv', 'txt', 'xls', 'xlsx'], true) || (! $isZip && ! $isOldExcel && ! $isText) || ($isZip && $this->unpackedBytes($file->getRealPath()) > 150_000_000)) {
            throw new RuntimeException('Choose the Excel or CSV file from your bank.');
        }

        return $this->save($bytes, $file->getClientOriginalName(), match (true) {
            $isZip => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $isOldExcel => 'application/vnd.ms-excel', default => 'text/csv',
        }, match (true) {
            $isZip => 'xlsx', $isOldExcel => 'xls', default => str_contains(strtolower(substr($bytes, 0, 2000)), '<t') ? 'html' : 'csv',
        });
    }

    /** A small file can unpack to a huge one. */
    private function unpackedBytes(string $path): int
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return PHP_INT_MAX;
        }

        $sum = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $sum += (int) ($zip->statIndex($i)['size'] ?? 0);
        }

        $zip->close();

        return $sum;
    }

    /** The type comes from what is inside the file, never from its name. */
    public function bytes(string $bytes, string $name): Document
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $ending = self::TYPES[$mime] ?? throw new RuntimeException("This kind of file cannot be stored: {$mime}");

        return $this->save($bytes, $name, $mime, $ending);
    }

    private function save(string $bytes, string $name, string $mime, string $ending): Document
    {
        $path = sprintf('companies/%s/%s/%s.%s', $this->context->requireCompanyId(), now()->format('Y-m'), Str::uuid7(), $ending);

        if (! Storage::disk(Document::disk())->put($path, $bytes)) {
            throw new RuntimeException('The file could not be stored.');
        }

        return Document::create([
            'added_by' => $this->context->userId(),
            'path' => $path,
            'name' => mb_substr((string) preg_replace('/[^\pL\pN ._()-]+/u', '_', basename($name)), 0, 200) ?: "file.{$ending}",
            'mime' => $mime,
            'bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
        ]);
    }
}
