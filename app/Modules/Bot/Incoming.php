<?php

declare(strict_types=1);

namespace App\Modules\Bot;

/** What a person sent: words, a pressed button, or a file. The same for WhatsApp and the website. */
final readonly class Incoming
{
    public function __construct(public string $text = '', public ?string $choice = null, public ?string $file = null, public string $fileName = 'bill') {}
}
