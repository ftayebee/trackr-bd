<?php

namespace App\Listeners\Billing;

use App\Events\Billing\TransactionPaymentFailed;
use App\Models\BillingAccount;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Notifications\PaymentFailed;
use App\Services\Billing\Coupons;
use App\Services\Billing\SubscriptionMapper;
use App\Services\Billing\TransactionLinker;
use App\Support\PlatformEvents;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Laravel\Paddle\Cashier;
use Laravel\Paddle\Events\SubscriptionCanceled;
use Laravel\Paddle\Events\SubscriptionCreated;
use Laravel\Paddle\Events\SubscriptionPaused;
use Laravel\Paddle\Events\SubscriptionUpdated;
use Laravel\Paddle\Events\TransactionCompleted;
use Laravel\Paddle\Events\TransactionUpdated;

/** Discovered listener: each handle* method receives the event its parameter names. */
class ApplySubscriptionEvent
{
    public function __construct(private readonly SubscriptionMapper $mapper) {}

    public function handleSubscription(SubscriptionCreated|SubscriptionUpdated|SubscriptionCanceled|SubscriptionPaused $event): void
    {
        $payload = $event->payload;
        $sub = $event->subscription->refresh();
        $next = $payload['data']['next_billed_at'] ?? null;
        $sub->forceFill(['next_billed_at' => $next ? Carbon::parse($next)->utc() : null])->save();
        $this->mapper->apply(
            $sub,
            $payload['data']['custom_data'] ?? [],
            Carbon::parse($payload['occurred_at'] ?? now())->utc(),
        );
        if ($event instanceof SubscriptionCreated) {
            app(Coupons::class)->markRedeemedByPaddle($sub->refresh(), $payload['data']['discount']['id'] ?? null);
        }
    }

    public function handleTransactionCompleted(TransactionCompleted $event): void
    {
        $t = $event->transaction;
        app(TransactionLinker::class)->link($t, $event->payload['data'] ?? []);
        PlatformEvents::fire('transaction.completed', [
            'transaction' => $t->paddle_id,
            'email' => $event->billable->email ?? null,
            'total' => $t->total,
            'currency' => $t->currency,
            'summary' => sprintf('%s paid %s %s', $event->billable->email ?? 'A customer', number_format(((int) $t->total) / 100, 2), $t->currency),
        ]);
    }

    public function handleTransactionUpdated(TransactionUpdated $event): void
    {
        app(TransactionLinker::class)->link($event->transaction, $event->payload['data'] ?? []);
    }

    public function handlePaymentFailed(TransactionPaymentFailed $event): void
    {
        $data = $event->payload['data'] ?? [];
        $billable = Cashier::findBillable($data['customer_id'] ?? '');
        if (! $billable instanceof BillingAccount) {
            return;
        }

        // The account comes from the subscription (verified like the mapper does), never from custom_data alone.
        $account = null;
        if ($sub = Subscription::where('paddle_id', $data['subscription_id'] ?? '')->first()) {
            $account = Workspace::find($sub->workspaceId());
            if ($account && (int) $billable->id !== (int) $account->billing_account_id) {
                $account = null;
            }
        }
        $workspaces = $account ? collect([$account]) : $billable->workspaces()->get();

        PlatformEvents::fire('transaction.payment_failed', [
            'transaction' => $data['id'] ?? null,
            'email' => $billable->email,
            'summary' => 'Payment failed for '.($account?->name ?? $billable->email),
        ]);

        foreach ($workspaces as $workspace) {
            /** @var Workspace $workspace */
            $recipients = $workspace->members()->wherePivotIn('role', ['owner', 'billing'])->get();
            Notification::send($recipients, new PaymentFailed($workspace));
        }
    }
}
