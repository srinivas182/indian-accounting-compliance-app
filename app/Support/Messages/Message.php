<?php

declare(strict_types=1);

namespace App\Support\Messages;

/** One message in plain words. It can go by email or by WhatsApp. */
final readonly class Message
{
    /**
     * @param  string  $template  The approved WhatsApp message with the same meaning
     * @param  list<string>  $lines
     * @param  list<string>  $payloads  What WhatsApp sends back for each button of the approved message
     */
    public function __construct(
        public string $template,
        public string $title,
        public array $lines,
        public ?string $button = null,
        public ?string $url = null,
        public array $payloads = [],
    ) {}
}
