<?php

declare(strict_types=1);

namespace App\Modules\People\Actions;

use App\Modules\Companies\Models\Membership;
use App\Modules\History\History;
use App\Modules\Identity\Models\User;
use App\Modules\People\Models\Invite;
use DomainException;
use Illuminate\Support\Facades\DB;

final readonly class AcceptInvite
{
    public function __construct(private History $history) {}

    /** @throws DomainException when the invite does not work any more */
    public function handle(Invite $invite, User $user): Membership
    {
        return DB::transaction(function () use ($invite, $user): Membership {
            $invite = Invite::query()->lockForUpdate()->findOrFail($invite->id);

            if (! $invite->works() || ! in_array($invite->contact, [$user->mobile, $user->email], true)) {
                throw new DomainException('This invite does not work any more.');
            }

            if ($user->name === '') {
                $user->update(['name' => $invite->name]);
            }

            // Someone who left before comes back to the same place, with the new role.
            $membership = Membership::query()->updateOrCreate(
                ['company_id' => $invite->company_id, 'user_id' => $user->id],
                ['role' => $invite->role, 'allowed' => [], 'approve_limit_paise' => 0, 'ended_at' => null],
            );
            $invite->update(['used_at' => now()]);
            $this->history->record('person.joined', $membership, after: ['name' => $user->name, 'role' => $invite->role->label()], byUserId: $user->id);

            return $membership;
        });
    }
}
