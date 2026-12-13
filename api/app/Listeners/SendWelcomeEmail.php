<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Verified;

/** While verification is required, the welcome email waits until the address is verified (once per account). */
class SendWelcomeEmail
{
    public function handle(Verified $event): void
    {
        $event->user->sendWelcomeOnce();
    }
}
