<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Identity\Actions\CheckCode;
use App\Modules\Identity\Actions\SendCode;
use App\Modules\Identity\Actions\SignIn;
use App\Modules\Identity\Enums\Channel;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\LoginCode;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Contact;
use App\Support\Company\CompanyContext;
use App\Support\WhatsApp\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Mobile or email, then a 6-digit code. Owners and CAs also confirm with their
 * other contact on a new device. No answer ever shows whether an account exists.
 */
final readonly class SignInController
{
    private const SESSION = 'sign_in';

    public function __construct(private SendCode $sendCode, private CheckCode $checkCode, private SignIn $signIn, private CompanyContext $context, private WhatsApp $whatsApp) {}

    public function show(): Response
    {
        return Inertia::render('sign-in/start', ['emailFirst' => $this->onlyEmail()]);
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate(['contact' => ['required', 'string', 'max:120']], ['contact.required' => 'Enter your mobile number or email.']);

        try {
            $contact = Contact::from($data['contact']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['contact' => $e->getMessage()]);
        }

        return $this->sendTo($request, $contact);
    }

    /** Also used by an invite, where the contact is already known. */
    public function sendTo(Request $request, Contact $contact): RedirectResponse
    {
        $this->limit($request, $contact);
        $this->sendCode->handle($contact);
        $request->session()->put(self::SESSION, ['contact' => $contact->value, 'channel' => $contact->channel()->value, 'sent_at' => now()->getTimestamp()]);

        return to_route('sign-in.code');
    }

    public function showCode(Request $request): Response|RedirectResponse
    {
        $state = $this->state($request);

        if ($state === null) {
            return to_route('sign-in');
        }

        $contact = Contact::from($state['contact']);
        $channel = Channel::from($state['channel']);

        return Inertia::render('sign-in/code', [
            'sentTo' => $channel === $contact->channel() ? $contact->hidden() : 'the email on your account, if there is one',
            'channel' => $channel->label(),
            'canUseEmail' => ! $contact->isEmail && ! isset($state['second_for']),
            'secondStep' => isset($state['second_for']),
            'resendIn' => max(0, LoginCode::RESEND_SECONDS - (now()->getTimestamp() - $state['sent_at'])),
        ]);
    }

    /** A new code, by the same way or by email. */
    public function resend(Request $request): RedirectResponse
    {
        $state = $this->state($request);

        if ($state === null) {
            return to_route('sign-in');
        }

        if (now()->getTimestamp() - $state['sent_at'] < LoginCode::RESEND_SECONDS) {
            throw ValidationException::withMessages(['code' => 'Please wait a few seconds, then ask for a new code.']);
        }

        $contact = Contact::from($state['contact']);
        $this->limit($request, $contact);
        $byEmail = $request->boolean('email') && ! $contact->isEmail && ! isset($state['second_for']);

        if ($byEmail) {
            // Says the same thing whether or not this number has an email.
            $email = User::query()->where('mobile', $contact->value)->value('email');
            $email === null ? null : $this->sendCode->handle($contact, Channel::Email, (string) $email);
        } else {
            $this->sendCode->handle($contact);
        }

        $request->session()->put(self::SESSION, [...$state, 'channel' => ($byEmail ? Channel::Email : $contact->channel())->value, 'sent_at' => now()->getTimestamp()]);

        return to_route('sign-in.code')->with('done', 'We sent a new code.');
    }

    public function check(Request $request): RedirectResponse
    {
        $state = $this->state($request);

        if ($state === null) {
            return to_route('sign-in');
        }

        $data = $request->validate(
            ['code' => ['required', 'digits:6'], 'remember' => ['boolean']],
            ['code.*' => 'Enter all 6 digits.'],
        );

        $contact = Contact::from($state['contact']);
        $result = $this->checkCode->handle($contact, $data['code']);

        if (is_string($result)) {
            throw ValidationException::withMessages(['code' => $result]);
        }

        $remember = (bool) ($data['remember'] ?? false);

        if (isset($state['second_for'])) {
            return $this->finish($request, User::query()->findOrFail($state['second_for']), $remember);
        }

        $user = User::query()->firstOrCreate([$contact->column() => $contact->value], ['name' => '']);
        $second = $this->secondContact($request, $user, $result);

        if ($second !== null) {
            $this->sendCode->handle($second);
            $request->session()->put(self::SESSION, ['contact' => $second->value, 'channel' => $second->channel()->value, 'sent_at' => now()->getTimestamp(), 'second_for' => $user->id]);

            return to_route('sign-in.code');
        }

        return $this->finish($request, $user, $remember);
    }

    public function out(Request $request): RedirectResponse
    {
        Device::query()->whereKey($request->session()->get('device_id'))->update(['ended_at' => now()]);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Cookie::queue(Cookie::forget(Device::COOKIE));

        return to_route('sign-in');
    }

    private function finish(Request $request, User $user, bool $remember): RedirectResponse
    {
        $request->session()->forget(self::SESSION);
        $this->signIn->handle($request, $user, $remember);

        return redirect()->intended(route('home'));
    }

    /** The other contact of an owner or CA who is on a new device. Null when no second step is needed or possible. */
    private function secondContact(Request $request, User $user, Channel $used): ?Contact
    {
        $other = $used === Channel::Email ? $user->mobile : $user->email;

        // A code that cannot arrive would lock the owner out.
        if ($used === Channel::Email && $this->onlyEmail()) {
            return null;
        }

        if ($other === null || Device::remembered($request->cookie(Device::COOKIE))?->user_id === $user->id) {
            return null;
        }

        $this->context->actAs($user->id);
        $needsIt = Membership::query()->where('user_id', $user->id)->whereNull('ended_at')->whereIn('role', [Role::Owner, Role::Ca])->exists();
        $this->context->clear();

        return $needsIt ? Contact::from($other) : null;
    }

    /** Until WhatsApp is approved, a live server can send codes only by email. */
    private function onlyEmail(): bool
    {
        return app()->isProduction() && ! $this->whatsApp->isReady();
    }

    private function limit(Request $request, Contact $contact): void
    {
        foreach (["code-to:{$contact->value}" => (int) config('auth.codes_per_contact'), "code-from:{$request->ip()}" => (int) config('auth.codes_per_network')] as $key => $most) {
            if (! RateLimiter::attempt($key, $most, fn () => true, 3600)) {
                $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
                throw ValidationException::withMessages(['contact' => $text = "Too many codes were asked for. Try again in {$minutes} minutes.", 'code' => $text]);
            }
        }
    }

    /** @return array{contact: string, channel: string, sent_at: int, second_for?: string}|null */
    private function state(Request $request): ?array
    {
        /** @var array{contact: string, channel: string, sent_at: int, second_for?: string}|null */
        return $request->session()->get(self::SESSION);
    }
}
