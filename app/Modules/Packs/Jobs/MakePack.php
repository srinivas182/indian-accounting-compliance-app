<?php

declare(strict_types=1);

namespace App\Modules\Packs\Jobs;

use App\Modules\Documents\Models\Document;
use App\Modules\Packs\Models\Pack;
use App\Modules\Packs\PackBuilder;
use App\Support\Company\CompanyContext;
use App\Support\Messages\Message;
use App\Support\Messages\Messenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class MakePack implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 840; // Less than "retry_after", so it never runs twice at the same time.

    public function __construct(public readonly string $companyId, public readonly string $packId) {}

    public function handle(CompanyContext $context, PackBuilder $builder, Messenger $messenger): void
    {
        $context->run($this->companyId, function () use ($builder, $messenger): void {
            $pack = Pack::query()->with('maker')->findOrFail($this->packId);
            ['file' => $file, 'files' => $files] = $builder->build($pack);

            try {
                $path = (string) Storage::disk(Document::disk())->putFileAs("companies/{$this->companyId}/packs", new File($file), "{$pack->id}.zip");
                $pack->update(['state' => 'ready', 'path' => $path, 'bytes' => filesize($file) ?: 0, 'files' => $files]);
            } finally {
                @unlink($file);
            }

            $messenger->toPerson($pack->maker, new Message(template: 'update', title: "Your pack is ready: {$pack->title()}", lines: [$files.' files and an Excel index. It stays here for '.Pack::KEEP_DAYS.' days.'], button: 'Open it', url: url("/c/{$this->companyId}/close/packs")));
        });
    }

    public function failed(?Throwable $e): void
    {
        app(CompanyContext::class)->run($this->companyId, fn () => Pack::query()->whereKey($this->packId)->update(['state' => 'failed']));
    }
}
