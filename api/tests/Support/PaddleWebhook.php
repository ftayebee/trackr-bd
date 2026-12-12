<?php

namespace Tests\Support;

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Sends Paddle Billing webhooks signed like Paddle does: Paddle-Signature: ts=…;h1=HMAC-SHA256("{ts}:{body}"). */
trait PaddleWebhook
{
    protected function paddleWebhook(string $type, array $data, ?string $eventId = null, ?string $occurredAt = null, ?string $secret = null): TestResponse
    {
        $body = json_encode([
            'event_id' => $eventId ?? 'evt_'.Str::random(12),
            'event_type' => $type,
            'occurred_at' => $occurredAt ?? now()->toIso8601ZuluString('microsecond'),
            'notification_id' => 'ntf_'.Str::random(12),
            'data' => $data,
        ]);
        $ts = time();
        $h1 = hash_hmac('sha256', "{$ts}:{$body}", $secret ?? (string) config('cashier.webhook_secret'));

        return $this->call('POST', '/paddle/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_PADDLE_SIGNATURE' => "ts={$ts};h1={$h1}",
        ], $body);
    }

    /** A Paddle subscription entity, as webhooks and the API return it. */
    protected function paddleSubscription(string $id, string $status, string $customerId, string $priceId, array $customData, array $extra = []): array
    {
        return array_replace([
            'id' => $id,
            'status' => $status,
            'customer_id' => $customerId,
            'currency_code' => 'USD',
            'next_billed_at' => now()->addMonth()->toIso8601ZuluString(),
            'paused_at' => null,
            'canceled_at' => null,
            'scheduled_change' => null,
            'updated_at' => now()->toIso8601ZuluString(),
            'items' => [['status' => 'active', 'quantity' => 1, 'price' => ['id' => $priceId, 'product_id' => 'pro_test']]],
            'custom_data' => $customData,
        ], $extra);
    }
}
