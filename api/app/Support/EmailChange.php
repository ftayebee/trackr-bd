<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\SecurityAlert;
use Illuminate\Support\Facades\Notification;

/**
 * Changing an account's email, from the profile page or by an admin. The old address hears about it.
 * While verification is required the new address must be verified; otherwise the account stays verified.
 */
class EmailChange
{
    public static function apply(User $user, string $newEmail): void
    {
        $old = $user->email;
        if (strcasecmp($old, $newEmail) === 0) {
            return;
        }

        $required = (bool) Settings::get('signup.require_verification');
        // A bounce belongs to the old address: the new one starts clean.
        $user->forceFill(['email' => $newEmail, 'email_bounced_at' => null] + ($required ? ['email_verified_at' => null] : []))->save();

        Notification::route('mail', $old)->notify(new SecurityAlert('email_changed', $newEmail));
        if ($required) {
            $user->sendEmailVerificationNotification();
        }
    }
}
