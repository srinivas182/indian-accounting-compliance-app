<?php

declare(strict_types=1);

namespace App\Modules\Bot;

/** One answer. Up to three choices are shown as buttons, more as a list. */
final readonly class Reply
{
    /** @param list<array{id: string, title: string}> $choices */
    public function __construct(public string $text, public array $choices = [], public ?string $url = null, public ?string $urlLabel = null) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['text' => $this->text, 'choices' => $this->choices, 'url' => $this->url, 'urlLabel' => $this->urlLabel];
    }
}
