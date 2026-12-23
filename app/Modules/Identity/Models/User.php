<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Companies\Models\Membership;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A person. One person can belong to several companies.
 * There is no password: sign-in uses a code (Sprint 1A).
 *
 * @property string $id
 * @property string $name
 * @property string|null $mobile
 * @property string|null $email
 * @property string $language
 */
#[UseFactory(UserFactory::class)]
final class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['name', 'mobile', 'email', 'language'];

    protected $hidden = ['remember_token'];

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }
}
