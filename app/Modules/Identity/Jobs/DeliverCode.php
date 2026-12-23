<?php

declare(strict_types=1);

namespace App\Modules\Identity\Jobs;

use App\Modules\Identity\Enums\Channel;
use App\Modules\Identity\Support\CodeSender;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** The code is encrypted while it waits in the queue. A late code is not sent at all. */
final class DeliverCode implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 5;

    public function __construct(private readonly Channel $channel, private readonly string $to, private readonly string $code, private readonly int $expires) {}

    public function handle(CodeSender $sender): void
    {
        if (now()->getTimestamp() < $this->expires) {
            $sender->send($this->channel, $this->to, $this->code);
        }
    }
}
