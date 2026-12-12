<?php

namespace App\Services\Notify;

use App\Mail\PlatformEventMail;
use App\Models\NotificationChannel;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Mail;

class EmailSender implements ChannelSender
{
    public function send(NotificationChannel $channel, string $event, array $payload, CarbonInterface $occurredAt): ?int
    {
        try {
            Mail::to($channel->config['recipients'] ?? [])->send(new PlatformEventMail($event, $payload, $occurredAt));
        } catch (\Throwable $e) {
            throw new DeliveryFailed(str($e->getMessage())->limit(400)->value());
        }

        return null;
    }

    public static function rules(): array
    {
        return ['config.recipients' => ['required', 'array', 'min:1', 'max:20'], 'config.recipients.*' => ['email']];
    }
}
