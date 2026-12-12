<?php

namespace App\Http\Controllers\Billing;

use App\Events\Billing\TransactionPaymentFailed;
use App\Http\Middleware\VerifyPaddleSignature;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Paddle\Events\TransactionCompleted;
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

        // One transaction per event: if handling fails part-way, the event record and every row it
        // wrote roll back together, so Paddle's retry of the same event id is processed again.
        return DB::transaction(function () use ($request, $eventId, $type, $occurredAt) {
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
        });
    }

    private function isStale(string $subscriptionId, Carbon $occurredAt): bool
    {
        $last = Subscription::where('paddle_id', $subscriptionId)->first()?->last_event_at;

        return $last && $last->gt($occurredAt);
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

    /** Cashier ignores a completed event for a transaction it already has (an admin's manual invoice): update it instead. */
    protected function handleTransactionCompleted(array $payload)
    {
        $data = $payload['data'];
        $transaction = $this->findTransaction($data['id']);
        if (! $transaction) {
            parent::handleTransactionCompleted($payload);

            return;
        }

        $transaction->update([
            'invoice_number' => $data['invoice_number'] ?? $transaction->invoice_number,
            'status' => $data['status'],
            'total' => $data['details']['totals']['total'],
            'tax' => $data['details']['totals']['tax'],
            'billed_at' => ! empty($data['billed_at']) ? Carbon::parse($data['billed_at'], 'UTC') : $transaction->billed_at,
        ]);
        TransactionCompleted::dispatch($transaction->billable, $transaction, $payload);
    }

    // Refunds and credits: keep the transaction's refund status in step with Paddle's review.
    protected function handleAdjustmentCreated(array $payload)
    {
        $this->applyAdjustment($payload['data']);
    }

    protected function handleAdjustmentUpdated(array $payload)
    {
        $this->applyAdjustment($payload['data']);
    }

    private function applyAdjustment(array $data): void
    {
        if (($data['action'] ?? null) === 'refund' && ! empty($data['transaction_id'])) {
            Transaction::where('paddle_id', $data['transaction_id'])->update(['refund_status' => $data['status'] ?? null]);
        }
    }

    protected function handleTransactionPaymentFailed(array $payload)
    {
        event(new TransactionPaymentFailed($payload));
    }
}
