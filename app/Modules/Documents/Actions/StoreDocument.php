<?php

declare(strict_types=1);

namespace App\Modules\Documents\Actions;

use App\Modules\Documents\Models\Document;
use App\Support\Company\CompanyContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final readonly class StoreDocument
{
    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    public function __construct(private CompanyContext $context) {}

    public function upload(UploadedFile $file): Document
    {
        return $this->bytes((string) $file->get(), $file->getClientOriginalName());
    }

    /** The type comes from what is inside the file, never from its name. */
    public function bytes(string $bytes, string $name): Document
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $ending = self::TYPES[$mime] ?? throw new RuntimeException("This kind of file cannot be stored: {$mime}");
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
