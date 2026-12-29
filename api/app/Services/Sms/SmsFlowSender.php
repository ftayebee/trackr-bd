<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Sends through SMSFlow BD's send API (https://smsflow.bd/docs/send-sms). */
class SmsFlowSender implements SmsSender
{
    private const TIMEOUT_SECONDS = 10;

    public function __construct(private readonly string $key, private readonly string $url) {}

    public function send(string $to, string $message, string $idempotencyKey): void
    {
        try {
            $response = Http::withToken($this->key)
                ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                ->timeout(self::TIMEOUT_SECONDS)
                ->asJson()
                ->post($this->url, ['to' => $to, 'message' => $message, 'type' => 'transactional']);
        } catch (ConnectionException $e) {
            throw new SmsFailed('SMSFlow BD could not be reached: '.$e->getMessage(), previous: $e);
        }

        if (! $response->successful()) {
            throw new SmsFailed("SMSFlow BD answered {$response->status()}: ".mb_substr($response->body(), 0, 200));
        }
    }
}
