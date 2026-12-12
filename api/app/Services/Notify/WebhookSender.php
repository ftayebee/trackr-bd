<?php

namespace App\Services\Notify;

use App\Models\NotificationChannel;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;

/**
 * POSTs {"event","occurred_at","data"} signed with the channel's secret:
 * X-Trackr-Signature: sha256=HMAC_SHA256("{timestamp}.{body}", secret).
 */
class WebhookSender implements ChannelSender
{
    public function send(NotificationChannel $channel, string $event, array $payload, CarbonInterface $occurredAt): ?int
    {
        $body = json_encode(['event' => $event, 'occurred_at' => $occurredAt->toIso8601ZuluString(), 'data' => (object) $payload]);
        $timestamp = (string) now()->getTimestamp();

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'X-Trackr-Event' => $event,
                    'X-Trackr-Timestamp' => $timestamp,
                    'X-Trackr-Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $channel->config['secret']),
                ])
                ->withBody($body, 'application/json')
                ->post($channel->config['url']);
        } catch (\Throwable $e) {
            throw new DeliveryFailed(str($e->getMessage())->limit(400)->value());
        }
        if (! $response->successful()) {
            throw new DeliveryFailed('The endpoint answered '.$response->status().'.', $response->status());
        }

        return $response->status();
    }

    public static function rules(): array
    {
        return ['config.url' => ['required', 'url:https,http', 'max:500']];
    }
}
