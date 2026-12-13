<?php

namespace App\Listeners;

use App\Notifications\SecurityAlert;
use Illuminate\Auth\Events\PasswordReset;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

/** Password changes made from the profile page notify directly (UpdateUserPassword). */
class SendSecurityAlert
{
    public function handlePasswordReset(PasswordReset $event): void
    {
        $event->user->notify(new SecurityAlert('password_changed'));
    }

    public function handleTwoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        $event->user->notify(new SecurityAlert('two_factor_enabled'));
    }

    public function handleTwoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        $event->user->notify(new SecurityAlert('two_factor_disabled'));
    }
}
