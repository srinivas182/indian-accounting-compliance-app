<?php

declare(strict_types=1);

namespace App\Modules\People\Http;

use App\Http\Middleware\EnterCompany;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\History\History;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Contact;
use App\Modules\People\Actions\ChangePerson;
use App\Modules\People\Actions\InvitePerson;
use App\Modules\People\Models\Invite;
use App\Support\Company\CompanyContext;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

final readonly class PeopleController
{
    public function __construct(private CompanyContext $context) {}

    public function index(): Response
    {
        return Inertia::render('people/index', $this->people());
    }

    /** Step 3 of setup. It uses the same list and the same form. */
    public function setup(): Response
    {
        return Inertia::render('setup/people', ['companyId' => $this->context->requireCompanyId(), ...$this->people()]);
    }

    public function finishSetup(): RedirectResponse
    {
        $this->company()->update(['setup_step' => null]);

        return to_route('company.home', $this->context->requireCompanyId());
    }

    public function invite(Request $request, InvitePerson $invite): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'contact' => ['required', 'string', 'max:120'],
            'role' => ['required', Rule::enum(Role::class)],
        ], ['name.required' => 'Enter the name.', 'contact.required' => 'Enter a mobile number or email.', 'role.*' => 'Choose what this person does.']);

        /** @var User $by */
        $by = $request->user();

        try {
            $invite->handle($this->company(), $by, trim($data['name']), Contact::from($data['contact']), Role::from($data['role']));
        } catch (InvalidArgumentException|DomainException $e) {
            throw ValidationException::withMessages(['contact' => $e->getMessage()]);
        }

        return back()->with('done', "Invite sent to {$data['name']}.");
    }

    public function inviteAgain(Request $request, string $company, string $id, InvitePerson $invite): RedirectResponse
    {
        $old = Invite::query()->open()->findOrFail($id);
        /** @var User $by */
        $by = $request->user();
        $invite->handle($this->company(), $by, $old->name, Contact::from($old->contact), $old->role);

        return back()->with('done', "Invite sent again to {$old->name}.");
    }

    public function cancelInvite(string $company, string $id): RedirectResponse
    {
        $invite = Invite::query()->open()->findOrFail($id);
        $invite->update(['cancelled_at' => now()]);

        return back()->with('done', "The invite to {$invite->name} does not work any more.");
    }

    public function change(Request $request, string $company, string $id, ChangePerson $change): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::enum(Role::class)],
            'allowed' => ['present', 'array'],
            'allowed.*' => [Rule::enum(Ability::class)],
            'approve_limit_paise' => ['required', 'integer', 'min:0', 'max:100000000'],
        ]);
        $person = $this->person($id);
        $this->orExplain(fn () => $change->change($person, Role::from($data['role']), array_map(Ability::from(...), array_values($data['allowed'])), $data['approve_limit_paise']));

        return back()->with('done', "Saved for {$person->user->name}.");
    }

    public function remove(string $company, string $id, ChangePerson $change): RedirectResponse
    {
        $person = $this->person($id);
        $this->orExplain(fn () => $change->remove($person));

        return back()->with('done', "{$person->user->name} cannot open your company any more.");
    }

    public function startPreview(Request $request, string $company, string $id, History $history): RedirectResponse
    {
        $person = $this->person($id);
        $request->session()->put(EnterCompany::PREVIEW, $person->id);
        $history->record('preview.started', $person, after: ['name' => $person->user->name]);

        return to_route('company.home', $company);
    }

    public function stopPreview(Request $request, string $company): RedirectResponse
    {
        $request->session()->forget(EnterCompany::PREVIEW);

        return to_route('people', $company);
    }

    /** @return array<string, mixed> */
    private function people(): array
    {
        $companyId = $this->context->requireCompanyId();

        return [
            'people' => Membership::query()->with('user')->where('company_id', $companyId)->whereNull('ended_at')->orderBy('created_at')->get()
                ->map(fn (Membership $m): array => [
                    'id' => $m->id,
                    'name' => $m->user->name,
                    'contact' => Contact::pretty($m->user->mobile ?? $m->user->email),
                    'role' => $m->role->value,
                    'allowed' => $m->allowed,
                    'approveLimitPaise' => $m->approve_limit_paise,
                    'joined' => $m->created_at?->format('j F Y'),
                    'isYou' => $m->user_id === $this->context->userId(),
                ])->all(),
            'invites' => Invite::query()->open()->orderBy('created_at')->get()
                ->map(fn (Invite $i): array => ['id' => $i->id, 'name' => $i->name, 'contact' => Contact::pretty($i->contact), 'role' => $i->role->value, 'expired' => $i->expires_at->isPast()])->all(),
            'roles' => array_map(fn (Role $r): array => [
                'value' => $r->value, 'label' => $r->label(), 'help' => $r->summary(), 'canBeAllowed' => array_map(fn (Ability $a) => $a->value, $r->canBeAllowed()),
            ], [Role::Accountant, Role::Staff, Role::Ca, Role::Owner]),
        ];
    }

    private function person(string $id): Membership
    {
        return Membership::query()->with('user')->where('company_id', $this->context->requireCompanyId())->whereNull('ended_at')->findOrFail($id);
    }

    private function company(): Company
    {
        return Company::query()->findOrFail($this->context->requireCompanyId());
    }

    /** @throws ValidationException */
    private function orExplain(callable $work): void
    {
        try {
            $work();
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['person' => $e->getMessage()]);
        }
    }
}
