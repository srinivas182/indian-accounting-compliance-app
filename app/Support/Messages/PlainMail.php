<?php

declare(strict_types=1);

namespace App\Support\Messages;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class PlainMail extends Mailable
{
    // Not called "message": Laravel uses that name inside every email view.
    public function __construct(public readonly Message $note) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->note->title);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.plain', text: 'mail.plain-text');
    }
}
