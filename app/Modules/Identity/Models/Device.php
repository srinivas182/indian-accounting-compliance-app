<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;

/**
 * A browser where a person is signed in. Ending it signs that browser out.
 *
 * @property string $id
 * @property string $user_id
 * @property string $name
 * @property Carbon|null $remembered_until
 * @property Carbon $last_used_at
 * @property Carbon|null $ended_at
 * @property-read User $user
 */
final class Device extends Model
{
    use HasUuids;

    public const COOKIE = 'device';

    /** Counted from the last use, so a person who opens the app now and then stays signed in. */
    public const REMEMBER_DAYS = 90;

    protected $fillable = ['user_id', 'token_hash', 'name', 'remembered_until', 'last_used_at', 'ended_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['remembered_until' => 'datetime', 'last_used_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Notes the use, and starts the days again. The browser must get the cookie again too. */
    public function used(Request $request): void
    {
        if ($this->last_used_at->gte(now()->subMinutes(5))) {
            return;
        }

        $token = $request->cookie(self::COOKIE);
        $isKept = $this->remembered_until !== null && is_string($token) && hash_equals($this->token_hash, hash('sha256', $token));
        $this->update(['last_used_at' => now(), ...($isKept ? ['remembered_until' => now()->addDays(self::REMEMBER_DAYS)] : [])]);

        if ($isKept) {
            Cookie::queue(self::cookie($token));
        }
    }

    public static function cookie(string $token): \Symfony\Component\HttpFoundation\Cookie
    {
        return Cookie::make(self::COOKIE, $token, self::REMEMBER_DAYS * 24 * 60, httpOnly: true, sameSite: 'lax');
    }

    public static function remembered(mixed $token): ?self
    {
        return is_string($token) && $token !== ''
            ? self::query()->where('token_hash', hash('sha256', $token))->whereNull('ended_at')->where('remembered_until', '>', now())->first()
            : null;
    }
}
