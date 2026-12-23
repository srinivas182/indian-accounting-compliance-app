<?php

declare(strict_types=1);

namespace App\Support\Messages;

use App\Modules\Identity\Support\Contact;
use App\Support\WhatsApp\WhatsApp;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** Encrypted while it waits, because a link inside can open an invite or an approval. */
final class DeliverMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 1800];

    public function __construct(public readonly string $to, public readonly Message $message) {}

    public function handle(WhatsApp $whatsApp): void
    {
        $to = Contact::from($this->to);

        $to->isEmail
            ? Mail::to($to->value)->send(new PlainMail($this->message))
            : $whatsApp->sendMessage($to->value, $this->message);
    }
}
