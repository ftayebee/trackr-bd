<?php

namespace App\Services\Sms;

/**
 * Production with no SMS key saved in Admin → Settings: every send fails, so the caller tells the user the code could not be
 * sent and follow-ups retry later. Nothing is written to the log, where a code would be readable.
 */
class UnconfiguredSmsSender implements SmsSender
{
    public function send(string $to, string $message, string $idempotencyKey): void
    {
        throw new SmsFailed('SMS is not configured: no SMS key is saved in Admin → Settings.');
    }
}
