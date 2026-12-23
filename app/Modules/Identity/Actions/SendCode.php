<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\Channel;
use App\Modules\Identity\Jobs\DeliverCode;
use App\Modules\Identity\Models\LoginCode;
use App\Modules\Identity\Support\Contact;
use Illuminate\Support\Facades\DB;

final readonly class SendCode
{
    /**
     * Sends a new code. Older codes for the same contact stop working.
     * $to is different from the contact only when a mobile user asked for the code by email.
     */
    public function handle(Contact $contact, ?Channel $channel = null, ?string $to = null): LoginCode
    {
        $channel ??= $contact->channel();
        $test = config('auth.test_code');
        $code = is_string($test) && $test !== '' && ! app()->isProduction() ? $test : sprintf('%06d', random_int(0, 999_999));

        $saved = DB::transaction(function () use ($contact, $channel, $code): LoginCode {
            LoginCode::query()->where('contact', $contact->value)->whereNull('used_at')->update(['used_at' => now()]);

            return LoginCode::create([
                'contact' => $contact->value,
                'channel' => $channel,
                'code_hash' => LoginCode::hash($contact->value, $code),
                'expires_at' => now()->addMinutes(LoginCode::MINUTES),
            ]);
        });

        DeliverCode::dispatch($channel, $to ?? $contact->value, $code, $saved->expires_at->getTimestamp());

        return $saved;
    }
}
