<?php

declare(strict_types=1);

namespace App\Modules\People\Actions;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\History\History;
use DomainException;
use Illuminate\Support\Facades\DB;

final readonly class ChangePerson
{
    public function __construct(private History $history) {}

    /** @param list<Ability> $allowed */
    public function change(Membership $membership, Role $role, array $allowed, int $approveLimitPaise): void
    {
        DB::transaction(function () use ($membership, $role, $allowed, $approveLimitPaise): void {
            if ($membership->role === Role::Owner && $role !== Role::Owner) {
                $this->keepAnOwner($membership);
            }

            $before = $this->describe($membership);
            $membership->update([
                'role' => $role,
                'allowed' => array_map(fn (Ability $a) => $a->value, array_values(array_filter($allowed, fn (Ability $a) => in_array($a, $role->canBeAllowed(), true)))),
                'approve_limit_paise' => $role === Role::Accountant ? $approveLimitPaise : 0,
            ]);
            $after = $this->describe($membership);

            if ($before !== $after) {
                $this->history->record('person.changed', $membership, $before, $after);
            }
        });
    }

    /** Access ends at once. Everything the person entered stays. */
    public function remove(Membership $membership): void
    {
        DB::transaction(function () use ($membership): void {
            if ($membership->role === Role::Owner) {
                $this->keepAnOwner($membership);
            }

            $membership->update(['ended_at' => now()]);
            $this->history->record('person.removed', $membership, before: $this->describe($membership));
        });
    }

    /** @throws DomainException */
    private function keepAnOwner(Membership $leaving): void
    {
        $others = Membership::query()->where('company_id', $leaving->company_id)->where('role', Role::Owner)
            ->whereNull('ended_at')->lockForUpdate()->get()->where('id', '!=', $leaving->id);

        if ($others->isEmpty()) {
            throw new DomainException('A company needs at least one owner. Make someone else an owner first.');
        }
    }

    /** @return array<string, mixed> */
    private function describe(Membership $membership): array
    {
        return [
            'name' => $membership->user->name,
            'role' => $membership->role->label(),
            'allowed' => $membership->allowed,
            'approve_limit_paise' => $membership->approve_limit_paise,
        ];
    }
}
