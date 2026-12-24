<?php

declare(strict_types=1);

namespace App\Support\WhatsApp;

use App\Modules\Bot\Reply;
use App\Support\Messages\Message;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Talks to the WhatsApp Cloud API. Without a key it only writes a line in the log, so work can go on. */
final class WhatsApp
{
    public function isReady(): bool
    {
        return filled(config('services.whatsapp.token')) && filled(config('services.whatsapp.phone_id'));
    }

    /** Uses Meta's approved "authentication" message, with a button that copies the code. */
    public function sendSignInCode(string $to, string $code): void
    {
        $this->send($to, [
            'type' => 'template',
            'template' => [
                'name' => config('services.whatsapp.code_template'),
                'language' => ['code' => 'en'],
                'components' => [
                    ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]],
                    ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $code]]],
                ],
            ],
        ]);
    }

    /** Uses an approved message with three parts: title, details and a link. */
    public function sendMessage(string $to, Message $message): void
    {
        $text = fn (string $words): array => ['type' => 'text', 'text' => (string) preg_replace('/\s+/', ' ', $words)];

        $this->send($to, [
            'type' => 'template',
            'template' => [
                'name' => $message->template,
                'language' => ['code' => 'en'],
                'components' => [
                    ['type' => 'body', 'parameters' => [$text($message->title), $text(implode(' ', $message->lines)), $text($message->url ?? (string) config('app.url'))]],
                    ...array_map(fn (string $payload, int $place): array => ['type' => 'button', 'sub_type' => 'quick_reply', 'index' => (string) $place, 'parameters' => [['type' => 'payload', 'payload' => $payload]]], $message->payloads, array_keys($message->payloads)),
                ],
            ],
        ]);
    }

    /** An answer inside a conversation. Allowed for 24 hours after the person wrote. */
    public function reply(string $to, Reply $reply): void
    {
        $words = $reply->text.($reply->url === null ? '' : "\n\n{$reply->urlLabel}: {$reply->url}");

        if ($reply->choices === []) {
            $this->send($to, ['type' => 'text', 'text' => ['body' => Str::limit($words, 4000), 'preview_url' => false]]);

            return;
        }

        $fits = count($reply->choices) <= 3 && collect($reply->choices)->every(fn (array $c): bool => mb_strlen($c['title']) <= 20);
        $this->send($to, ['type' => 'interactive', 'interactive' => [
            'type' => $fits ? 'button' : 'list',
            'body' => ['text' => Str::limit($words, 1000)],
            'action' => $fits
                ? ['buttons' => array_map(fn (array $c): array => ['type' => 'reply', 'reply' => $c], $reply->choices)]
                : ['button' => 'Choose', 'sections' => [['title' => 'Choose', 'rows' => array_map(fn (array $c): array => mb_strlen($c['title']) <= 24
                    ? $c
                    : ['id' => $c['id'], 'title' => Str::limit($c['title'], 23, '…'), 'description' => Str::limit($c['title'], 70)], array_slice($reply->choices, 0, 10))]]],
        ]]);
    }

    /** Blue ticks and "typing", so the person knows that it arrived. */
    public function seen(string $messageId): void
    {
        if ($this->isReady()) {
            rescue(fn () => $this->api()->post($this->address('messages'), ['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $messageId, 'typing_indicator' => ['type' => 'text']]), report: false);
        }
    }

    /** A photo or PDF that a person sent. Null when it is gone or too large. */
    public function file(string $mediaId): ?string
    {
        $url = $this->api()->retry(3, 500)->get(sprintf('https://graph.facebook.com/%s/%s', config('services.whatsapp.version'), rawurlencode($mediaId)))->json('url');

        // The key goes only to Meta.
        if (! is_string($url) || preg_match('#^https://([a-z0-9-]+\.)*(fbsbx|facebook|whatsapp)\.(com|net)/#', $url) !== 1) {
            return null;
        }

        $bytes = $this->api()->timeout(60)->retry(3, 500)->get($url)->body();

        return $bytes === '' || strlen($bytes) > config('documents.max_kilobytes') * 1024 ? null : $bytes;
    }

    private function api(): PendingRequest
    {
        return Http::withToken((string) config('services.whatsapp.token'))->timeout(15);
    }

    private function address(string $what): string
    {
        return sprintf('https://graph.facebook.com/%s/%s/%s', config('services.whatsapp.version'), config('services.whatsapp.phone_id'), $what);
    }

    /** @param array<string, mixed> $message */
    private function send(string $to, array $message): void
    {
        if (! $this->isReady()) {
            // Never the message itself: it may hold a code or private details.
            Log::info('WhatsApp is not set up. A message was not sent.', ['type' => $message['type'] ?? null]);

            return;
        }

        $this->api()->post($this->address('messages'), ['messaging_product' => 'whatsapp', 'to' => ltrim($to, '+'), ...$message])->throw();
    }
}
