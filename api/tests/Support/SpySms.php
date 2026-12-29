<?php

namespace Tests\Support;

use App\Services\Sms\SmsFailed;
use App\Services\Sms\SmsSender;

/** Records every SMS instead of sending it; set $fail to make the provider refuse. */
class SpySms implements SmsSender
{
    /** @var list<array{to: string, message: string, key: string}> */
    public array $sent = [];

    /** @var list<string> the idempotency key of every attempt, failed ones included */
    public array $keys = [];

    public bool $fail = false;

    public function send(string $to, string $message, string $idempotencyKey): void
    {
        $this->keys[] = $idempotencyKey;
        if ($this->fail) {
            throw new SmsFailed('The provider refused the message.');
        }
        $this->sent[] = ['to' => $to, 'message' => $message, 'key' => $idempotencyKey];
    }

    /** The 6-digit code in the last message. */
    public function lastCode(): string
    {
        preg_match('/\b(\d{6})\b/', end($this->sent)['message'], $m);

        return $m[1];
    }
}
