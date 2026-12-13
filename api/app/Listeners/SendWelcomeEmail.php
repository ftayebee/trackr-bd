<?php

namespace App\Listeners;

use App\Notifications\WelcomeNotification;
use Illuminate\Auth\Events\Verified;

/** While verification is required, the welcome email waits until the address is verified. */
class SendWelcomeEmail
{
    public function handle(Verified $event): void
    {
        $event->user->notify(new WelcomeNotification);
    }
}
