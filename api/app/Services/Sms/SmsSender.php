<?php

namespace App\Services\Sms;

interface SmsSender
{
    /**
     * Send one SMS. The idempotency key makes a retry of the same message safe: the provider sends it once.
     *
     * @throws SmsFailed when the provider refuses the message or cannot be reached
     */
    public function send(string $to, string $message, string $idempotencyKey): void;
}
