<?php

declare(strict_types=1);

namespace App\Modules\Bot\Http;

use App\Modules\Bot\Jobs\AnswerWhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Meta calls this for each WhatsApp message. It answers fast and leaves the work to the queue. */
final class WhatsAppHook
{
    /** Meta asks once, when the address is added on its page. */
    public function confirm(Request $request): Response
    {
        $ours = config('services.whatsapp.verify_token');
        abort_unless(is_string($ours) && $ours !== '' && hash_equals($ours, $request->string('hub_verify_token')->toString()), 403);

        return response($request->string('hub_challenge')->toString(), 200, ['Content-Type' => 'text/plain']);
    }

    public function receive(Request $request): JsonResponse
    {
        $secret = config('services.whatsapp.app_secret');
        abort_unless(is_string($secret) && $secret !== '', 404);
        abort_unless(hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('X-Hub-Signature-256')), 403);

        foreach ((array) $request->input('entry', []) as $entry) {
            foreach ((array) data_get($entry, 'changes', []) as $change) {
                if ((string) data_get($change, 'value.metadata.phone_number_id') !== (string) config('services.whatsapp.phone_id')) {
                    continue;
                }

                foreach ((array) data_get($change, 'value.messages', []) as $message) {
                    $this->take($message);
                }

                foreach ((array) data_get($change, 'value.statuses', []) as $status) {
                    // Only the reason. The number of the person stays out of the log.
                    data_get($status, 'status') === 'failed' && Log::warning('A WhatsApp message did not arrive.', ['code' => data_get($status, 'errors.0.code')]);
                }
            }
        }

        return response()->json(['ok' => true]);
    }

    private function take(mixed $message): void
    {
        $id = data_get($message, 'id');
        $from = data_get($message, 'from');
        $type = data_get($message, 'type');

        // Meta sends a message again when an answer is slow.
        if (! is_string($id) || ! is_string($from) || ! is_string($type) || ! ctype_digit($from) || ! Cache::add('whatsapp:'.hash('sha256', $id), true, now()->addDays(8))) {
            return;
        }

        $word = fn (string $path): string => is_string($value = data_get($message, $path)) ? mb_substr($value, 0, 1000) : '';
        AnswerWhatsApp::dispatch(
            messageId: $id,
            from: '+'.$from,
            type: $type,
            text: $word('text.body'),
            choice: $word('interactive.button_reply.id') ?: $word('interactive.list_reply.id') ?: $word('button.payload') ?: null,
            mediaId: $word('image.id') ?: $word('document.id') ?: null,
            fileName: $word('document.filename') ?: 'photo.jpg',
        );
    }
}
