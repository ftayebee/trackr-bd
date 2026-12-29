<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/** Stands in while no SMS key is saved in Admin → Settings (local development): the message goes to the log, not to a phone. */
class LogSmsSender implements SmsSender
{
    public function send(string $to, string $message, string $idempotencyKey): void
    {
        Log::info('SMS not sent (no SMS key saved in Admin → Settings)', ['to' => $to, 'message' => $message]);
    }
}
