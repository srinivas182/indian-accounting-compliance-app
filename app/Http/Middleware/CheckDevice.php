<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Identity\Models\Device;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs a remembered browser in again, and signs an ended one out at once. */
final class CheckDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guest()) {
            $this->welcomeBack($request);

            return $next($request);
        }

        $id = $request->session()->get('device_id');

        if (is_string($id)) {
            $device = Device::query()->find($id);

            if ($device === null || $device->ended_at !== null || $device->user_id !== Auth::id()) {
                Auth::logout();
                $request->session()->invalidate();

                return redirect()->route('sign-in');
            }

            $this->touch($device);
        }

        return $next($request);
    }

    private function welcomeBack(Request $request): void
    {
        $device = Device::remembered($request->cookie(Device::COOKIE));

        if ($device !== null) {
            Auth::login($device->user);
            $request->session()->regenerate();
            $request->session()->put('device_id', $device->id);
            $this->touch($device);
        }
    }

    private function touch(Device $device): void
    {
        if ($device->last_used_at->lt(now()->subMinutes(5))) {
            $device->update(['last_used_at' => now()]);
        }
    }
}
