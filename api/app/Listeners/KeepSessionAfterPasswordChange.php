<?php

namespace App\Listeners;

use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Events\PasswordUpdatedViaController;

/**
 * Sanctum's AuthenticateSession keeps a fingerprint of the password in the session and signs the session out when
 * it no longer matches: that is what ends other browsers' sessions after a password change. It only refreshes the
 * fingerprint on /api requests, and the password form posts to Fortify's /auth route, so without this the browser
 * that made the change was signed out on its next request too. Refresh it here for this session only.
 */
class KeepSessionAfterPasswordChange
{
    public function handle(PasswordUpdatedViaController $event): void
    {
        $request = request();
        if (! $request->hasSession()) {
            return;
        }

        foreach (Arr::wrap(config('sanctum.guard', 'web')) as $name) {
            $guard = Auth::guard($name);
            if (! $guard instanceof SessionGuard || $guard->id() !== $event->user->getAuthIdentifier()) {
                continue;
            }
            $password = $event->user->getAuthPassword();
            $request->session()->put("password_hash_{$name}", method_exists($guard, 'hashPasswordForCookie')
                ? $guard->hashPasswordForCookie($password)
                : $password);
        }
    }
}
