<?php

namespace App\Services\Notify;

use App\Mail\PlatformEventMail;
use App\Models\NotificationChannel;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Mail;

class EmailSender implements ChannelSender
{
    public function send(NotificationChannel $channel, string $event, array $payload, CarbonInterface $occurredAt): ?int
    {
        $to = self::recipients($channel);
        if ($to === []) {
            throw new DeliveryFailed('No recipients: the channel has no addresses and no platform admins.');
        }
        try {
            Mail::to($to)->send(new PlatformEventMail($event, $payload, $occurredAt));
        } catch (\Throwable $e) {
            throw new DeliveryFailed(str($e->getMessage())->limit(400)->value());
        }

        return null;
    }

    /**
     * The channel's addresses, plus every platform admin's when all_admins is on. Admins are looked up at send time,
     * so an admin added later gets the next alert.
     *
     * @return list<string>
     */
    public static function recipients(NotificationChannel $channel): array
    {
        $to = $channel->config['recipients'] ?? [];
        if (! empty($channel->config['all_admins'])) {
            $to = [...$to, ...User::where('is_admin', true)->whereNotNull('email')->pluck('email')->all()];
        }

        return array_values(array_unique(array_map('strtolower', $to)));
    }

    public static function rules(): array
    {
        return [
            'config.all_admins' => ['sometimes', 'boolean'],
            'config.recipients' => ['required_unless:config.all_admins,true', 'array', 'max:20'],
            'config.recipients.*' => ['email'],
        ];
    }
}
