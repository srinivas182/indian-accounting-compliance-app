<?php

declare(strict_types=1);

namespace App\Modules\Companies\Models;

use App\Modules\Companies\Enums\Role;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A person's place in a company.
 *
 * It does not use BelongsToCompany, because a person must be able to list
 * their own companies before choosing one. PostgreSQL allows exactly that:
 * your own rows to read, and only the current company's rows to change.
 *
 * @property string $id
 * @property string $company_id
 * @property string $user_id
 * @property Role $role
 * @property Carbon|null $ended_at
 */
final class Membership extends Model
{
    use HasUuids;

    protected $fillable = ['company_id', 'user_id', 'role', 'ended_at'];

    protected function casts(): array
    {
        return ['role' => Role::class, 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
