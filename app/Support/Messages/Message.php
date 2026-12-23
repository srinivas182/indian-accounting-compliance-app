<?php

declare(strict_types=1);

namespace App\Support\Messages;

/** One message in plain words. It can go by email or by WhatsApp. */
final readonly class Message
{
    /**
     * @param  string  $template  The approved WhatsApp message with the same meaning
     * @param  list<string>  $lines
     */
    public function __construct(
        public string $template,
        public string $title,
        public array $lines,
        public ?string $button = null,
        public ?string $url = null,
    ) {}
}
