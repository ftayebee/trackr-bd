<?php

namespace App\Listeners\Billing;

use App\Events\Billing\TransactionPaymentFailed;
use App\Models\BillingAccount;
use App\Models\Container;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Notifications\PaymentFailed;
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

        // The container comes from the subscription (verified like the mapper does), never from custom_data alone.
        $container = null;
        if ($sub = Subscription::where('paddle_id', $data['subscription_id'] ?? '')->first()) {
            $container = Container::with('workspace')->find(str_replace('container:', '', $sub->type));
            if ($container && ! in_array((int) $billable->id, array_map('intval', array_filter([$container->billing_account_id, $container->workspace->billing_account_id])), true)) {
                $container = null;
            }
        }
        $workspaces = $container ? collect([$container->workspace]) : $billable->workspaces()->get();

        PlatformEvents::fire('transaction.payment_failed', [
            'transaction' => $data['id'] ?? null,
            'email' => $billable->email,
            'summary' => 'Payment failed for '.($container ? "{$container->workspace->name} / {$container->name}" : $billable->email),
        ]);

        foreach ($workspaces as $workspace) {
            /** @var Workspace $workspace */
            $recipients = $workspace->members()->wherePivotIn('role', ['owner', 'billing'])->get();
            Notification::send($recipients, new PaymentFailed($workspace, $container?->name));
        }
    }
}
