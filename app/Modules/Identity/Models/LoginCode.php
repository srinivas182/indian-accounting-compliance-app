<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Enums\Channel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Only a hash of the code is kept.
 *
 * @property string $id
 * @property string $contact
 * @property Channel $channel
 * @property string $code_hash
 * @property int $tries
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property Carbon $created_at
 */
final class LoginCode extends Model
{
    use HasUuids, MassPrunable;

    public const MAX_TRIES = 5;

    public const MINUTES = 5;

    public const RESEND_SECONDS = 30;

    protected $fillable = ['contact', 'channel', 'code_hash', 'expires_at'];

    protected function casts(): array
    {
        return ['channel' => Channel::class, 'tries' => 'integer', 'expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    public static function hash(string $contact, string $code): string
    {
        return hash_hmac('sha256', $contact.'|'.$code, (string) config('app.key'));
    }

    /** @return Builder<LoginCode> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDay());
    }
}
