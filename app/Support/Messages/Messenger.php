<?php

declare(strict_types=1);

namespace App\Support\Messages;

use App\Modules\Identity\Support\Contact;

/** Puts a message in the queue. Pages never wait for WhatsApp or email. */
final class Messenger
{
    public function send(Contact $to, Message $message): void
    {
        DeliverMessage::dispatch($to->value, $message)->afterCommit();
    }
}
