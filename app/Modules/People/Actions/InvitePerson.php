<?php

declare(strict_types=1);

namespace App\Modules\People\Actions;

use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\History\History;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Contact;
use App\Modules\People\Models\Invite;
use App\Support\Messages\Message;
use App\Support\Messages\Messenger;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class InvitePerson
{
    public function __construct(private History $history, private Messenger $messenger) {}

    /**
     * Sends an invite. A new one for the same contact replaces the old one.
     *
     * @throws DomainException with words that can be shown to the person
     */
    public function handle(Company $company, User $by, string $name, Contact $contact, Role $role): Invite
    {
        $already = Membership::query()->where('company_id', $company->id)->whereNull('ended_at')
            ->whereHas('user', fn ($query) => $query->where($contact->column(), $contact->value))->exists();

        if ($already) {
            throw new DomainException('This person is already in your company.');
        }

        $token = Str::random(48);

        return DB::transaction(function () use ($company, $by, $name, $contact, $role, $token): Invite {
            Invite::query()->open()->where('contact', $contact->value)->update(['cancelled_at' => now()]);

            $invite = Invite::create([
                'invited_by' => $by->id,
                'name' => $name,
                'contact' => $contact->value,
                'role' => $role,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(Invite::DAYS),
            ]);

            $this->history->record('person.invited', $invite, after: ['name' => $name, 'role' => $role->label()]);
            $this->messenger->send($contact, new Message(
                template: 'invite',
                title: "{$by->name} invited you to {$company->name}",
                lines: ["You will join as {$role->label()}: ".lcfirst($role->summary()).'.', 'The invite works for 7 days, and only for you.'],
                button: 'See the invite',
                url: route('invite', ['companyId' => $company->id, 'token' => $token]),
            ));

            return $invite;
        });
    }
}
