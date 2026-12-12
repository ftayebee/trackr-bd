<?php

namespace App\Jobs;

use App\Models\NotificationDelivery;
use App\Services\Notify\ChannelSender;
use App\Services\Notify\DeliveryFailed;
use App\Services\Notify\EmailSender;
use App\Services\Notify\SlackSender;
use App\Services\Notify\WebhookSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Delivers one queued platform event to one channel, retrying three times. */
class DeliverPlatformEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [10, 60, 300];

    public function __construct(public int $deliveryId)
    {
        $this->onQueue('notify');
    }

    public function handle(): void
    {
        $delivery = NotificationDelivery::with('channel')->find($this->deliveryId);
        if (! $delivery || ! $delivery->channel) {
            return;
        }

        self::deliver($delivery, rethrow: true);
    }

    /** Send now and record the outcome on the delivery row. */
    public static function deliver(NotificationDelivery $delivery, bool $rethrow): NotificationDelivery
    {
        try {
            $code = self::sender($delivery->channel->type)
                ->send($delivery->channel, $delivery->event, $delivery->payload ?? [], $delivery->created_at ?? now());
            $delivery->forceFill(['status' => 'sent', 'response_code' => $code, 'error' => null, 'attempts' => $delivery->attempts + 1])->save();
        } catch (DeliveryFailed $e) {
            $delivery->forceFill([
                'status' => 'failed', 'response_code' => $e->responseCode,
                'error' => str($e->getMessage())->limit(480)->value(), 'attempts' => $delivery->attempts + 1,
            ])->save();
            if ($rethrow) {
                throw $e;
            }
        }

        return $delivery;
    }

    public static function sender(string $type): ChannelSender
    {
        return match ($type) {
            'email' => app(EmailSender::class),
            'slack' => app(SlackSender::class),
            'webhook' => app(WebhookSender::class),
        };
    }
}
