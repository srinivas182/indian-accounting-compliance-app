<?php

declare(strict_types=1);

namespace App\Modules\Companies\Support;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Models\Membership;
use Illuminate\Auth\Access\AuthorizationException;
use LogicException;

/**
 * Whose eyes the page is seen with. During "Preview as" it is the other person,
 * so every rule and every list behaves exactly as it does for them.
 */
final class CurrentMember
{
    private ?Membership $membership = null;

    private bool $preview = false;

    public function set(Membership $membership, bool $preview = false): void
    {
        $this->membership = $membership;
        $this->preview = $preview;
    }

    public function clear(): void
    {
        $this->membership = null;
        $this->preview = false;
    }

    public function get(): Membership
    {
        return $this->membership ?? throw new LogicException('No company is open.');
    }

    public function isKnown(): bool
    {
        return $this->membership !== null;
    }

    public function isPreview(): bool
    {
        return $this->preview;
    }

    public function userId(): string
    {
        return $this->get()->user_id;
    }

    public function may(Ability $ability): bool
    {
        return $this->get()->may($ability);
    }

    /** @throws AuthorizationException */
    public function must(Ability $ability): void
    {
        $this->may($ability) || throw new AuthorizationException;
    }
}
