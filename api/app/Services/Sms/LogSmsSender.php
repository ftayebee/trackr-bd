<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/** Stands in while no SMSFLOW_API_KEY is set (local development): the message goes to the log, not to a phone. */
class LogSmsSender implements SmsSender
{
    public function send(string $to, string $message, string $idempotencyKey): void
    {
        Log::info('SMS not sent (no SMSFLOW_API_KEY)', ['to' => $to, 'message' => $message]);
    }
}
