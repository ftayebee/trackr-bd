<?php

namespace App\Services\Notify;

use App\Models\NotificationChannel;
use App\Support\PlatformEvents;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;

class SlackSender implements ChannelSender
{
    public function send(NotificationChannel $channel, string $event, array $payload, CarbonInterface $occurredAt): ?int
    {
        try {
            $response = Http::timeout(10)->post($channel->config['url'], ['text' => PlatformEvents::summary($event, $payload)]);
        } catch (\Throwable $e) {
            throw new DeliveryFailed(str($e->getMessage())->limit(400)->value());
        }
        if (! $response->successful()) {
            throw new DeliveryFailed('Slack answered '.$response->status().': '.str($response->body())->limit(200), $response->status());
        }

        return $response->status();
    }

    public static function rules(): array
    {
        return ['config.url' => ['required', 'url:https', 'max:500']];
    }
}
