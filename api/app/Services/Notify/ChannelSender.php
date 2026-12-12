<?php

namespace App\Services\Notify;

use App\Models\NotificationChannel;
use Carbon\CarbonInterface;

interface ChannelSender
{
    /**
     * Deliver one event. Returns the HTTP status code when there is one.
     *
     * @throws DeliveryFailed
     */
    public function send(NotificationChannel $channel, string $event, array $payload, CarbonInterface $occurredAt): ?int;

    /** @return array<string, mixed> validation rules for this channel type's config */
    public static function rules(): array;
}
