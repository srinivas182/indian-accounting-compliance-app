<?php

declare(strict_types=1);

namespace App\Modules\Bot;

use Illuminate\Support\Facades\Cache;

/** Where a conversation stands: what was asked last, and the last entry. Forgotten after a day, and nothing is lost: drafts stay in the inbox. */
final class Talk
{
    public ?string $step = null;

    public ?string $about = null;

    public ?string $last = null;

    /** @var array<string, mixed>|null a payment that is not made yet */
    public ?array $plan = null;

    public function __construct(private readonly string $key, public readonly string $channel)
    {
        $kept = Cache::get($key);

        if (is_array($kept)) {
            [$this->step, $this->about, $this->last, $this->plan] = [$kept['step'] ?? null, $kept['about'] ?? null, $kept['last'] ?? null, $kept['plan'] ?? null];
        }
    }

    public function wait(string $step, string $about): void
    {
        [$this->step, $this->about] = [$step, $about];
    }

    public function done(): void
    {
        [$this->step, $this->about] = [null, null];
    }

    public function save(): void
    {
        Cache::put($this->key, ['step' => $this->step, 'about' => $this->about, 'last' => $this->last, 'plan' => $this->plan], now()->addDay());
    }
}
