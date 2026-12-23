<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\Channel;
use App\Modules\Identity\Models\LoginCode;
use App\Modules\Identity\Support\Contact;
use Illuminate\Support\Facades\DB;

final readonly class CheckCode
{
    /** Returns how the right code travelled, or words that say what to do next. */
    public function handle(Contact $contact, string $typed): Channel|string
    {
        return DB::transaction(function () use ($contact, $typed): Channel|string {
            $code = LoginCode::query()->where('contact', $contact->value)->whereNull('used_at')
                ->latest()->lockForUpdate()->first();

            if ($code === null || $code->expires_at->isPast()) {
                return 'This code has expired. Send a new one.';
            }

            if ($code->tries >= LoginCode::MAX_TRIES) {
                return 'Too many tries. Send a new code.';
            }

            if (hash_equals($code->code_hash, LoginCode::hash($contact->value, $typed))) {
                $code->forceFill(['used_at' => now()])->save();

                return $code->channel;
            }

            $code->increment('tries');
            $left = LoginCode::MAX_TRIES - $code->tries;

            return match (true) {
                $left <= 0 => 'Too many tries. Send a new code.',
                $left === 1 => 'That code did not match. 1 try left.',
                default => "That code did not match. {$left} tries left.",
            };
        });
    }
}
