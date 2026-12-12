<?php

namespace App\Http\Controllers\Billing;

use App\Events\Billing\TransactionPaymentFailed;
use App\Http\Middleware\VerifyPaddleSignature;
use App\Models\Subscription;
use App\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Laravel\Paddle\Http\Controllers\WebhookController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cashier's webhook controller with two guards in front: every event is recorded once by its
 * Paddle event id (a replay is acknowledged and skipped), and a subscription event older than the
 * last one applied to that subscription is skipped, so Cashier's rows never move backwards.
 */
class PaddleWebhookController extends WebhookController
{
    public function __construct()
    {
        $this->middleware(VerifyPaddleSignature::class);
    }

    public function __invoke(Request $request)
    {
        $eventId = (string) $request->input('event_id');
        $type = (string) $request->input('event_type');
        $occurredAt = $request->filled('occurred_at') ? Carbon::parse($request->input('occurred_at'))->utc() : now();
        if ($eventId === '' || $type === '') {
            return new Response('Not a Paddle notification', 422);
        }

        try {
            $event = WebhookEvent::create(['event_id' => $eventId, 'event_type' => $type, 'occurred_at' => $occurredAt]);
        } catch (UniqueConstraintViolationException) {
            return new Response('Already processed');
        }

        if (str_starts_with($type, 'subscription.') && $this->isStale((string) $request->input('data.id'), $occurredAt)) {
            $event->forceFill(['processed_at' => now()])->save();

            return new Response('Older than the last applied event');
        }

        $response = parent::__invoke($request);
        $event->forceFill(['processed_at' => now()])->save();

        return $response;
    }

    private function isStale(string $subscriptionId, Carbon $occurredAt): bool
    {
        $last = Subscription::where('paddle_id', $subscriptionId)->value('last_event_at');

        return $last && Carbon::parse($last)->gt($occurredAt);
    }

    // Paddle event types Cashier has no handler for; their payload is a full subscription entity.
    protected function handleSubscriptionPastDue(array $payload)
    {
        $this->handleSubscriptionUpdated($payload);
    }

    protected function handleSubscriptionResumed(array $payload)
    {
        $this->handleSubscriptionUpdated($payload);
    }

    protected function handleSubscriptionActivated(array $payload)
    {
        $this->handleSubscriptionUpdated($payload);
    }

    protected function handleTransactionPaymentFailed(array $payload)
    {
        event(new TransactionPaymentFailed($payload));
    }
}
