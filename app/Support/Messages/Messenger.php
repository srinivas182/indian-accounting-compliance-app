<?php

declare(strict_types=1);

namespace App\Support\Messages;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Contact;
use App\Support\WhatsApp\WhatsApp;

/** Puts a message in the queue. Pages never wait for WhatsApp or email. */
final readonly class Messenger
{
    public function __construct(private WhatsApp $whatsApp) {}

    public function send(Contact $to, Message $message): void
    {
        DeliverMessage::dispatch($to->value, $message)->afterCommit();
    }

    /** WhatsApp first and email as the backup. Important messages go both ways. */
    public function toPerson(User $person, Message $message, bool $everyWay = false): void
    {
        $byWhatsApp = $person->mobile !== null && ($this->whatsApp->isReady() || $person->email === null);

        if ($byWhatsApp) {
            $this->send(Contact::from($person->mobile), $message);
        }

        if ($person->email !== null && ($everyWay || ! $byWhatsApp)) {
            $this->send(Contact::from($person->email), $message);
        }
    }
}
