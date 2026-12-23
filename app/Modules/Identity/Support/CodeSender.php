<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Enums\Channel;
use App\Modules\Identity\Mail\SignInCode;
use App\Support\WhatsApp\WhatsApp;
use Illuminate\Support\Facades\Mail;

final readonly class CodeSender
{
    public function __construct(private WhatsApp $whatsApp) {}

    public function send(Channel $channel, string $to, string $code): void
    {
        match ($channel) {
            Channel::Email => Mail::to($to)->send(new SignInCode($code)),
            Channel::WhatsApp => $this->whatsApp->sendSignInCode($to, $code),
        };
    }
}
