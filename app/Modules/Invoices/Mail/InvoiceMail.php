<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Comes from our address in the company's name. Answers go to the person who sent it. */
final class InvoiceMail extends Mailable
{
    /** @param list<string> $words */
    public function __construct(
        public readonly string $company,
        public readonly ?string $answerTo,
        public readonly string $about,
        public readonly array $words,
        public readonly string $url,
        private readonly string $pdf,
        private readonly string $fileName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), $this->company),
            replyTo: $this->answerTo === null ? [] : [new Address($this->answerTo)],
            subject: $this->about,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.invoice', text: 'mail.invoice-text');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromData(fn (): string => $this->pdf, $this->fileName)->withMime('application/pdf')];
    }
}
