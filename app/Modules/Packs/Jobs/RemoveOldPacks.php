<?php

declare(strict_types=1);

namespace App\Modules\Packs\Jobs;

use App\Modules\Documents\Models\Document;
use App\Modules\Packs\Models\Pack;
use App\Support\Company\CompanyContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/** A pack is only a copy. The entries and files themselves stay. */
final class RemoveOldPacks implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $companyId) {}

    public function handle(CompanyContext $context): void
    {
        $context->run($this->companyId, fn () => Pack::query()->where('created_at', '<', now()->subDays(Pack::KEEP_DAYS))->get()->each(function (Pack $pack): void {
            $pack->path === null || Storage::disk(Document::disk())->delete($pack->path);
            $pack->delete();
        }));
    }
}
