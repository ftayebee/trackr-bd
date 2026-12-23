<?php

namespace App\Services\Payments;

use App\Models\GatewayInvoice;
use App\Models\GatewaySubscription;
use App\Notifications\PaymentFailed;
use App\Notifications\PaymentReceived;
use App\Services\Billing\ContainerPlans;
use App\Services\Payments\Gateways\StripeGateway;
use App\Support\Money;
use App\Support\PlatformEvents;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/** Applies verified Stripe webhook events to local subscriptions and invoices. */
class StripeEvents
{
    /** Stripe subscriptions canceled while handling this event. */
    private array $canceled = [];

    public function __construct(
        private readonly StripeGateway $stripe,
        private readonly LocalBilling $billing,
        private readonly ContainerPlans $plans,
    ) {}

    public function apply(array $event): void
    {
        $object = $event['data']['object'] ?? [];
        match ($event['type'] ?? '') {
            'checkout.session.completed' => $this->sessionCompleted($object),
            'invoice.paid' => $this->invoicePaid($object),
            'invoice.payment_failed' => $this->paymentFailed($object),
            'customer.subscription.updated' => $this->updated($object),
            'customer.subscription.deleted' => $this->deleted($object),
            default => null,
        };
    }

    private function sessionCompleted(array $session): void
    {
        if (($session['mode'] ?? null) !== 'subscription' || empty($session['subscription'])) {
            return;
        }
        $sub = GatewaySubscription::where('gateway', 'stripe')->find($session['metadata']['gateway_subscription_id'] ?? 0);
        if (! $sub) {
            return;
        }
        if (! $sub->external_id) {
            $sub->forceFill(['external_id' => $session['subscription']])->save();
        }
        if ($sub->status !== 'pending' && ! $sub->isLive()) {
            // Finished a checkout we had already replaced or canceled: stop Stripe from billing it.
            $this->refuse($sub, $session['subscription'], 'the checkout was finished after it was replaced or canceled');

            return;
        }
        // Delayed payment methods complete the session before the money arrives; invoice.paid activates those.
        if (in_array($session['payment_status'] ?? 'paid', ['paid', 'no_payment_required'], true)) {
            $this->activate($sub, $session['subscription']);
        }
    }

    private function invoicePaid(array $invoice): void
    {
        $stripeId = self::subscriptionOf($invoice);
        $sub = $this->find($stripeId);
        if (! $sub || GatewayInvoice::where('paid_gateway', 'stripe')->where('reference', $invoice['id'])->exists()) {
            return;
        }
        if ($sub->status === 'pending') {
            $this->activate($sub, $stripeId);
            $sub->refresh();
        }
        $period = $invoice['lines']['data'][0]['period'] ?? [];
        $start = isset($period['start']) ? Carbon::createFromTimestamp($period['start']) : now();
        $end = isset($period['end']) ? Carbon::createFromTimestamp($period['end']) : $sub->current_period_end;

        $refused = $this->billing->refusal($sub);
        $record = GatewayInvoice::create([
            'gateway_subscription_id' => $sub->id, 'workspace_id' => $sub->workspace_id, 'container_id' => $sub->container_id,
            'plan_id' => $sub->plan_id, 'interval' => $sub->interval, 'currency' => strtoupper($invoice['currency'] ?? 'usd'),
            'amount_minor' => (int) ($invoice['amount_paid'] ?? 0), 'status' => $refused ? 'paid_late' : 'paid', 'period_start' => $start, 'period_end' => $end,
            'due_at' => $start, 'paid_at' => now(), 'paid_gateway' => 'stripe', 'reference' => $invoice['id'],
        ]);
        if ($refused) {
            $this->refuse($sub, $stripeId, $refused);
            $this->billing->orphaned($record, "charged by Stripe, but not applied: {$refused}");

            return;
        }
        if ($end && (! $sub->current_period_end || $end->gt($sub->current_period_end))) {
            $sub->current_period_end = $end;
        }
        $sub->forceFill(['status' => 'active'])->save();
        $container = $sub->container;
        if ($container && ! $container->trashed() && $container->billing_state === 'past_due') {
            $container->forceFill(['billing_state' => null])->save();
        }
        $record->loadMissing('workspace');
        Notification::send($this->billing->billingContacts($record), new PaymentReceived($record));
        PlatformEvents::fire('transaction.completed', [
            'workspace' => $record->workspace->name, 'invoice' => $record->number, 'gateway' => 'stripe',
            'summary' => "{$record->workspace->name}: ".Money::format($record->amount_minor, $record->currency).' via stripe',
        ]);
    }

    private function paymentFailed(array $invoice): void
    {
        $sub = $this->find(self::subscriptionOf($invoice));
        if (! $sub || ! $sub->isLive()) {
            return;
        }
        $sub->update(['status' => 'past_due']);
        $container = $sub->container;
        if ($container && ! $container->trashed()) {
            $container->forceFill(['billing_state' => 'past_due'])->save();
        }
        $workspace = $sub->workspace;
        $recipients = $workspace->members()->wherePivotIn('role', ['owner', 'billing'])->get();
        Notification::send($recipients, new PaymentFailed($workspace, $container?->name));
        PlatformEvents::fire('subscription.past_due', [
            'workspace' => $workspace->name, 'container' => $container?->name, 'gateway' => 'stripe',
            'summary' => "{$workspace->name} / {$container?->name}: card payment failed (stripe)",
        ]);
    }

    private function updated(array $object): void
    {
        $sub = $this->find($object['id'] ?? null);
        if (! $sub || ! $sub->isLive()) {
            return;
        }
        $sub->forceFill(array_filter([
            'cancel_at_period_end' => (bool) ($object['cancel_at_period_end'] ?? false),
            'current_period_end' => self::periodEdge($object, 'current_period_end'),
        ], fn ($v) => $v !== null))->save();
    }

    private function deleted(array $object): void
    {
        $sub = $this->find($object['id'] ?? null);
        if ($sub && ! in_array($sub->status, ['ended', 'canceled'], true)) {
            $this->billing->end($sub, 'canceled', 'canceled in Stripe');
        }
    }

    private function activate(GatewaySubscription $sub, string $stripeId): void
    {
        if ($sub->status !== 'pending') {
            return;
        }
        if ($refused = $this->billing->refusal($sub)) {
            $this->refuse($sub, $stripeId, $refused);

            return;
        }
        $remote = $this->stripe->retrieve($stripeId);
        $sub->forceFill([
            'status' => 'active',
            'external_id' => $stripeId,
            'external_customer_id' => $remote['customer'] ?? null,
            'external_item_id' => $remote['items']['data'][0]['id'] ?? null,
            'current_period_start' => self::periodEdge($remote, 'current_period_start') ?? now(),
            'current_period_end' => self::periodEdge($remote, 'current_period_end'),
        ])->save();
        $container = $sub->container;
        if ($container && ! $container->trashed()) {
            $this->plans->assign($container, $sub->plan, ['billing_state' => null, 'comped_plan_id' => null, 'comped_until' => null]);
        }
        $sub->loadMissing('workspace');
        $where = ($sub->workspace?->name ?? 'deleted workspace').' / '.($container?->name ?? 'deleted container');
        PlatformEvents::fire('subscription.created', [
            'workspace' => $sub->workspace?->name, 'container' => $container?->name, 'gateway' => 'stripe',
            'summary' => "{$where}: ".($sub->plan?->name ?? 'a plan').' (stripe)',
        ]);
    }

    /** Cancel at Stripe a subscription that must not bill, and close it here. Payments it took are flagged by the caller. */
    private function refuse(GatewaySubscription $sub, string $stripeId, string $why): void
    {
        if (! in_array($stripeId, $this->canceled, true)) {
            try {
                $this->stripe->cancelNow($stripeId);
            } catch (GatewayException $e) {
                // Already canceled at Stripe is fine; anything else fails the webhook so Stripe retries it.
                if (($this->stripe->retrieve($stripeId)['status'] ?? null) !== 'canceled') {
                    throw $e;
                }
            }
            $this->canceled[] = $stripeId;
        }
        if (! in_array($sub->status, ['ended', 'canceled'], true)) {
            $this->billing->end($sub, 'canceled', "canceled at Stripe: {$why}");
        }
        Log::warning('Stripe subscription refused', ['subscription' => $stripeId, 'local' => $sub->id, 'why' => $why]);
    }

    /** The subscription an invoice belongs to, in the 2024-06-20 shape or the newer (2025-03-31+) one. */
    private static function subscriptionOf(array $invoice): ?string
    {
        return $invoice['subscription'] ?? $invoice['parent']['subscription_details']['subscription'] ?? null;
    }

    /** A subscription's period start or end: top level in 2024-06-20, on its items in 2025-03-31 and later. */
    private static function periodEdge(array $subscription, string $field): ?Carbon
    {
        $ts = $subscription[$field] ?? $subscription['items']['data'][0][$field] ?? null;

        return $ts ? Carbon::createFromTimestamp($ts) : null;
    }

    /** By Stripe subscription id; an event that beats checkout.session.completed is matched through the subscription's metadata. */
    private function find(?string $stripeId): ?GatewaySubscription
    {
        if (! $stripeId) {
            return null;
        }
        $sub = GatewaySubscription::where('gateway', 'stripe')->where('external_id', $stripeId)->latest('id')->first();
        if ($sub) {
            return $sub;
        }
        $localId = $this->stripe->retrieve($stripeId)['metadata']['gateway_subscription_id'] ?? null;
        $sub = $localId ? GatewaySubscription::where('gateway', 'stripe')->find($localId) : null;
        if (! $sub) {
            Log::warning('Stripe event for an unknown subscription', ['subscription' => $stripeId]);

            return null;
        }
        $sub->update(['external_id' => $stripeId]);

        return $sub;
    }
}
