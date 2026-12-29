<?php

namespace App\Support;

use App\Jobs\DeliverPlatformEvent;
use App\Models\NotificationChannel;
use App\Models\NotificationDelivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Platform events routed to admin channels (email, Slack, signed webhooks). */
class PlatformEvents
{
    public const EVENTS = [
        'customer.signed_up' => 'A customer signed up',
        'plan.requested' => 'A custom plan was requested',
        'subscription.created' => 'Subscription created',
        'subscription.canceled' => 'Subscription canceled',
        'subscription.past_due' => 'Subscription past due',
        'transaction.completed' => 'Payment received',
        'transaction.payment_failed' => 'Payment failed',
        'refund.created' => 'Refund requested',
        'payment.orphaned' => 'Payment needs a refund (subscription had ended)',
        'container.error' => 'Container error',
        'domain.acme_failed' => 'Certificate could not be issued',
        'certificate.expired' => 'Certificate expired',
        'usage.blocked' => 'Container blocked over its limit',
        'paddle.sync_failed' => 'Paddle sync failed',
        'webhook.signature_failed' => 'Paddle webhook signature failed',
        'mail.failed' => 'An email to a customer could not be sent',
        'mail.unreachable' => 'Mail server unreachable',
        'sms.code_limit' => 'Daily limit of SMS codes reached',
    ];

    /** Queue one delivery per enabled channel routed to $event. Never throws for delivery problems. */
    public static function fire(string $event, array $payload): void
    {
        if (! array_key_exists($event, self::EVENTS)) {
            throw new \InvalidArgumentException("Unknown platform event: {$event}");
        }

        try {
            $channelIds = DB::table('notification_routes')
                ->join('notification_channels', 'notification_channels.id', '=', 'notification_routes.channel_id')
                ->where('notification_routes.event', $event)
                ->where('notification_channels.enabled', true)
                ->pluck('notification_channels.id');

            foreach ($channelIds as $channelId) {
                $delivery = NotificationDelivery::create([
                    'channel_id' => $channelId, 'event' => $event, 'payload' => $payload, 'status' => 'pending',
                ]);
                DeliverPlatformEvent::dispatch($delivery->id);
            }
        } catch (\Throwable $e) {
            // An admin alert must never break the action that raised it.
            Log::error('Could not queue platform event', ['event' => $event, 'error' => $e->getMessage()]);
        }
    }

    /** One line for Slack and email subjects. */
    public static function summary(string $event, array $payload): string
    {
        $label = self::EVENTS[$event] ?? ($event === 'test' ? 'Test event from Trackr' : $event);
        $detail = $payload['summary'] ?? $payload['host'] ?? $payload['email'] ?? $payload['container'] ?? null;

        return $detail ? "{$label}: {$detail}" : $label;
    }

    /** @return list<NotificationChannel> */
    public static function catalogue(): array
    {
        return collect(self::EVENTS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()->all();
    }
}
