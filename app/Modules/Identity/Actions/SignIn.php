<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Companies\Models\Membership;
use App\Modules\History\History;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\DeviceName;
use App\Support\Company\CompanyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

final readonly class SignIn
{
    public function __construct(private CompanyContext $context, private History $history) {}

    /** Signs the person in on this browser and writes the browser down, so they can end it later. */
    public function handle(Request $request, User $user, bool $remember): Device
    {
        $token = Str::random(60);
        $until = $remember ? now()->addDays(Device::REMEMBER_DAYS) : null;

        Device::remembered($request->cookie(Device::COOKIE))?->update(['ended_at' => now()]);

        $device = Device::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'name' => DeviceName::from((string) $request->userAgent()),
            'remembered_until' => $until,
            'last_used_at' => now(),
        ]);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('device_id', $device->id);

        Cookie::queue($remember
            ? Cookie::make(Device::COOKIE, $token, Device::REMEMBER_DAYS * 24 * 60, httpOnly: true, sameSite: 'lax')
            : Cookie::forget(Device::COOKIE));

        $this->writeHistory($user, $device);

        return $device;
    }

    /** Each company of this person can see that they signed in. */
    private function writeHistory(User $user, Device $device): void
    {
        $this->context->actAs($user->id);

        foreach (Membership::query()->where('user_id', $user->id)->whereNull('ended_at')->pluck('company_id') as $companyId) {
            $this->context->run((string) $companyId, fn () => $this->history->record('signed.in', $user, after: ['device' => $device->name], byUserId: $user->id));
        }

        $this->context->clear();
    }
}
