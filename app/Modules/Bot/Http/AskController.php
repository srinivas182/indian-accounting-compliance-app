<?php

declare(strict_types=1);

namespace App\Modules\Bot\Http;

use App\Modules\Bot\Bot;
use App\Modules\Bot\Incoming;
use App\Modules\Bot\Talk;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Documents\Actions\StoreDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** "Ask me" on the website. The same bot as on WhatsApp. */
final readonly class AskController
{
    public function __invoke(Request $request, string $company, Bot $bot, CurrentMember $member): JsonResponse
    {
        $data = $request->validate([
            'text' => ['nullable', 'string', 'max:1000'],
            'choice' => ['nullable', 'string', 'max:120'],
            'file' => ['nullable', 'file', 'mimetypes:'.implode(',', array_keys(StoreDocument::TYPES)), 'max:'.config('documents.max_kilobytes')],
        ], ['file.*' => 'Send a photo (JPG or PNG) or a PDF, up to 15 MB.']);
        $file = $request->file('file');
        $key = "{$company}:{$member->userId()}";
        $in = new Incoming($data['text'] ?? '', $data['choice'] ?? null, $file?->get() ?: null, $file?->getClientOriginalName() ?? 'bill');

        return response()->json(Cache::lock("ask:{$key}", 120)->block(100, fn () => $bot->answer($in, new Talk("talk:website:{$key}", 'website')))->toArray());
    }
}
