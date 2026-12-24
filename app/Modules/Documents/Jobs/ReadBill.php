<?php

declare(strict_types=1);

namespace App\Modules\Documents\Jobs;

use App\Modules\Companies\Models\Company;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Reading\BillReader;
use App\Modules\Documents\Reading\FileText;
use App\Modules\Documents\Reading\PictureLook;
use App\Modules\Expenses\Actions\FillFromBill;
use App\Support\Company\CompanyContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class ReadBill implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 150;

    public function __construct(public readonly string $companyId, public readonly string $documentId) {}

    public function handle(CompanyContext $context, BillReader $reader, FileText $text, FillFromBill $fill): void
    {
        $context->run($this->companyId, function () use ($reader, $text, $fill): void {
            $document = Document::query()->findOrFail($this->documentId);
            $company = Company::query()->findOrFail($this->companyId);
            $file = (string) tempnam(sys_get_temp_dir(), 'bill');
            $picture = null;

            try {
                file_put_contents($file, Storage::disk(Document::disk())->get($document->path));
                $picture = $document->mime === 'application/pdf' ? $text->firstPage($file, 90) : null;

                if ($picture !== null) {
                    $preview = $document->path.'.png';
                    Storage::disk(Document::disk())->put($preview, (string) file_get_contents($picture));
                    $document->preview_path = $preview;
                }

                $document->look = PictureLook::of($picture ?? $file);
                $document->facts = $reader->read($file, $document->mime, $company->gstin)->toArray();
                $document->reading = 'done';
                $document->save();
                $fill->handle($document);
            } finally {
                @unlink($file);
                $picture === null ?: @unlink($picture);
            }
        });
    }

    /** The person can still type the values. */
    public function failed(?Throwable $e): void
    {
        app(CompanyContext::class)->run($this->companyId, fn () => Document::query()->whereKey($this->documentId)->update(['reading' => 'failed']));
    }
}
