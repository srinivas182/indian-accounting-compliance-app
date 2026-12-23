<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Actions\CheckCode;
use App\Modules\Identity\Actions\SendCode;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Contact;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** A person's own name, contacts and signed-in devices. */
final readonly class YouController
{
    private const SESSION = 'new_contact';

    public function show(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('you/index', [
            'name' => $user->name,
            'mobile' => $user->mobile === null ? null : Contact::pretty($user->mobile),
            'email' => $user->email,
            'waiting' => $request->session()->get(self::SESSION),
            'devices' => Device::query()->where('user_id', $user->id)->whereNull('ended_at')
                ->where(fn ($q) => $q->where('remembered_until', '>', now())->orWhere('last_used_at', '>', now()->subMinutes((int) config('session.lifetime'))))
                ->orderByDesc('last_used_at')->get()
                ->map(fn (Device $d): array => ['id' => $d->id, 'name' => $d->name, 'lastUsed' => $d->last_used_at->diffForHumans(), 'isThis' => $d->id === $request->session()->get('device_id')])->all(),
        ]);
    }

    public function rename(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']], ['name.required' => 'Enter your name.']);
        $this->user($request)->update($data);

        return back()->with('done', 'Saved.');
    }

    /** A new number or email is saved only after its own code is right. */
    public function sendContactCode(Request $request, SendCode $send): RedirectResponse
    {
        $request->validate(['contact' => ['required', 'string', 'max:120']], ['contact.required' => 'Enter a mobile number or email.']);

        try {
            $contact = Contact::from($request->string('contact')->toString());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['contact' => $e->getMessage()]);
        }

        if (! RateLimiter::attempt("code-to:{$contact->value}", 5, fn () => true, 3600)) {
            throw ValidationException::withMessages(['contact' => 'Too many codes were asked for. Try again in an hour.']);
        }

        $send->handle($contact);
        $request->session()->put(self::SESSION, $contact->value);

        return back();
    }

    public function saveContact(Request $request, CheckCode $check): RedirectResponse
    {
        $request->validate(['code' => ['required', 'digits:6']], ['code.*' => 'Enter all 6 digits.']);
        $saved = $request->session()->get(self::SESSION);
        abort_unless(is_string($saved), 404);
        $contact = Contact::from($saved);
        $result = $check->handle($contact, $request->string('code')->toString());

        if (is_string($result)) {
            throw ValidationException::withMessages(['code' => $result]);
        }

        $request->session()->forget(self::SESSION);

        try {
            $this->user($request)->update([$contact->column() => $contact->value]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['contact' => 'You already have another account with this contact. Sign in with it, or use a different one.']);
        }

        return back()->with('done', 'Saved. You can sign in with it from now on.');
    }

    public function forgetContact(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION);

        return back();
    }

    public function endDevice(Request $request, string $company, string $id): RedirectResponse
    {
        Device::query()->where('user_id', $this->user($request)->id)->findOrFail($id)->update(['ended_at' => now()]);

        return back()->with('done', 'Signed out on that device.');
    }

    public function endOthers(Request $request): RedirectResponse
    {
        Device::query()->where('user_id', $this->user($request)->id)->whereNull('ended_at')
            ->where('id', '!=', $request->session()->get('device_id'))->update(['ended_at' => now()]);

        return back()->with('done', 'Signed out everywhere else.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
