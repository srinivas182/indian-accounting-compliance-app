<?php

declare(strict_types=1);

namespace App\Modules\People\Http;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Models\Company;
use App\Modules\Identity\Http\SignInController;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Contact;
use App\Modules\People\Actions\AcceptInvite;
use App\Modules\People\Models\Invite;
use App\Support\Company\CompanyContext;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The page behind the invite link. It shows what the person can see before they join. */
final readonly class InviteController
{
    public function __construct(private CompanyContext $context) {}

    public function show(Request $request, string $companyId, string $token): Response
    {
        return $this->inCompany($companyId, function () use ($request, $companyId, $token): Response {
            $invite = $this->find($token);
            $user = $request->user();

            if ($invite === null || ! $invite->works()) {
                // An old link still says who to ask. A made-up link says nothing about any company.
                return Inertia::render('people/invite-ended', ['by' => $invite?->inviter->name]);
            }

            $abilities = $invite->role->abilities();

            return Inertia::render('people/invite', [
                'by' => $invite->inviter->name,
                'company' => Company::query()->findOrFail($companyId)->name,
                'role' => $invite->role->label(),
                'can' => [
                    ['title' => 'Send bills and expenses', 'note' => 'Photo, PDF or a message', 'yes' => in_array(Ability::AddExpenses, $abilities, true)],
                    ['title' => 'See everyone\'s bills', 'note' => 'Not only your own', 'yes' => in_array(Ability::SeeAllExpenses, $abilities, true)],
                    ['title' => 'See bank and card statements', 'note' => 'And match them with bills', 'yes' => in_array(Ability::SeeBank, $abilities, true)],
                    ['title' => 'See profit', 'note' => 'The owner can allow it later', 'yes' => in_array(Ability::SeeProfit, $abilities, true)],
                ],
                'sentTo' => Contact::from($invite->contact)->hidden(),
                'wrongPerson' => $user instanceof User && ! in_array($invite->contact, [$user->mobile, $user->email], true),
                'signedIn' => $user !== null,
            ]);
        });
    }

    public function accept(Request $request, string $companyId, string $token, AcceptInvite $accept, SignInController $signIn): RedirectResponse
    {
        return $this->inCompany($companyId, function () use ($request, $companyId, $token, $accept, $signIn): RedirectResponse {
            $invite = $this->find($token);
            $here = route('invite', ['companyId' => $companyId, 'token' => $token]);

            if ($invite === null || ! $invite->works()) {
                return redirect()->to($here);
            }

            $user = $request->user();

            // Not signed in yet: the code goes straight to the invited number, so nothing is typed.
            if (! $user instanceof User) {
                $request->session()->put('url.intended', $here);

                return $signIn->sendTo($request, Contact::from($invite->contact));
            }

            try {
                $accept->handle($invite, $user);
            } catch (DomainException) {
                return redirect()->to($here);
            }

            return to_route('company.home', $companyId)->with('done', 'Welcome. You are in.');
        });
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function inCompany(string $companyId, callable $work): mixed
    {
        abort_unless(Str::isUuid($companyId), 404);

        return $this->context->run($companyId, $work(...));
    }

    private function find(string $token): ?Invite
    {
        return Invite::query()->with('inviter')->where('token_hash', hash('sha256', $token))->first();
    }
}
