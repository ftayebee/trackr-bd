<?php

namespace App\Notifications\Concerns;

/**
 * Keeps trying a queued email for about six hours, so a mail server that is down or refusing us for a while
 * delays the email instead of losing it. Links inside are made when the email is sent, so they are fresh.
 * When the last try fails, admins hear about it (mail.failed, see AppServiceProvider).
 */
trait RetriesMail
{
    public int $tries = 9;

    /** @return list<int> seconds between tries: 1m, 5m, 15m, 30m, then hourly */
    public function backoff(): array
    {
        return [60, 300, 900, 1800, 3600, 3600, 3600, 3600];
    }
}
