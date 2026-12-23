<?php

declare(strict_types=1);

namespace App\Support\WhatsApp;

use App\Support\Messages\Message;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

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
                'components' => [['type' => 'body', 'parameters' => [$text($message->title), $text(implode(' ', $message->lines)), $text($message->url ?? (string) config('app.url'))]]],
            ],
        ]);
    }

    /** @param array<string, mixed> $message */
    private function send(string $to, array $message): void
    {
        if (! $this->isReady()) {
            // Never the message itself: it may hold a code or private details.
            Log::info('WhatsApp is not set up. A message was not sent.', ['type' => $message['type'] ?? null]);

            return;
        }

        Http::withToken((string) config('services.whatsapp.token'))
            ->timeout(10)
            ->post(sprintf('https://graph.facebook.com/%s/%s/messages', config('services.whatsapp.version'), config('services.whatsapp.phone_id')), [
                'messaging_product' => 'whatsapp', 'to' => ltrim($to, '+'), ...$message,
            ])
            ->throw();
    }
}
