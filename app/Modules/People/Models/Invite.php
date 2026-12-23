<?php

declare(strict_types=1);

namespace App\Modules\People\Models;

use App\Modules\Companies\Enums\Role;
use App\Modules\Identity\Models\User;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $company_id
 * @property string $invited_by
 * @property string $name
 * @property string $contact
 * @property Role $role
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property Carbon|null $cancelled_at
 * @property-read User $inviter
 */
final class Invite extends Model
{
    use BelongsToCompany, HasUuids;

    public const DAYS = 7;

    protected $fillable = ['invited_by', 'name', 'contact', 'role', 'token_hash', 'expires_at', 'used_at', 'cancelled_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['role' => Role::class, 'expires_at' => 'datetime', 'used_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /** @param Builder<Invite> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('used_at')->whereNull('cancelled_at');
    }

    public function works(): bool
    {
        return $this->used_at === null && $this->cancelled_at === null && $this->expires_at->isFuture();
    }
}
