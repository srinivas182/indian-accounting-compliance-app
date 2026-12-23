<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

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

    public const REMEMBER_DAYS = 30;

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

    public static function remembered(mixed $token): ?self
    {
        return is_string($token) && $token !== ''
            ? self::query()->where('token_hash', hash('sha256', $token))->whereNull('ended_at')->where('remembered_until', '>', now())->first()
            : null;
    }
}
