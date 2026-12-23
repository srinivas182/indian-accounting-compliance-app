<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

enum Channel: string
{
    case WhatsApp = 'whatsapp';
    case Email = 'email';

    public function label(): string
    {
        return $this === self::WhatsApp ? 'WhatsApp' : 'email';
    }
}
