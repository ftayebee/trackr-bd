<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\Container;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\PlatformEvents;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Applies a Cashier subscription's state to the container it bills. Webhook custom_data can be
 * set by anyone opening a checkout, so the container must belong to the claimed workspace and the
 * payer must be the container's or the workspace's billing account; otherwise nothing changes.
 */
class SubscriptionMapper
{
    public const LIVE = ['active', 'trialing', 'past_due', 'paused'];

    /** Type prefix for subscriptions that could not be verified against a container. */
    public const UNVERIFIED = 'unverified:';

    /** Called with the container after its plan changed (Tasks 12 and 13 re-check limits). */
    public static array $planChanged = [];

    public function apply(Subscription $sub, array $customData, CarbonInterface $occurredAt): void
    {
        if ($sub->last_event_at && $sub->last_event_at->gt($occurredAt)) {
            return;
        }
        $sub->forceFill(['last_event_at' => $occurredAt])->save();

        $container = $this->resolve($sub, $customData);
        if ($container) {
            $this->map($container, $sub);
        } elseif (! str_starts_with((string) $sub->type, self::UNVERIFIED)) {
            // Cashier stored the type from custom_data, which the payer controls. Retype the row so
            // lookups by container type (billing page, checkout, cancel, suspension, MRR) skip it.
            $sub->forceFill(['type' => self::UNVERIFIED.$sub->paddle_id])->save();
        }
    }

    /** Apply the subscription's current state to a container already known to be its own. */
    public function map(Container $container, Subscription $sub): void
    {
        match (true) {
            in_array($sub->status, ['active', 'trialing'], true) => $this->activate($container, $sub),
            $sub->status === 'past_due' => $this->pastDue($container, $sub),
            $sub->status === 'canceled', $sub->status === 'paused' && ! $sub->paused_by_suspension => $this->end($container, $sub),
            default => null,
        };
    }

    private function resolve(Subscription $sub, array $customData): ?Container
    {
        $container = Container::with('workspace')->find($customData['container_id'] ?? null);
        $reason = match (true) {
            ! $container => 'container not found or deleted',
            $container->workspace_id !== ($customData['workspace_id'] ?? null) => 'container is not in the claimed workspace',
            $sub->type !== $container->subscriptionType() => 'subscription type does not match the container',
            $sub->billable_type !== (new BillingAccount)->getMorphClass() => 'unexpected billable',
            ! in_array((int) $sub->billable_id, array_map('intval', array_filter([$container->billing_account_id, $container->workspace->billing_account_id])), true) => 'payer is not this container\'s billing account',
            default => null,
        };
        if ($reason) {
            Log::warning('Paddle subscription ignored: '.$reason, ['subscription' => $sub->paddle_id, 'custom_data' => $customData]);

            return null;
        }

        return $container;
    }

    private function activate(Container $container, Subscription $sub): void
    {
        $plan = Plan::forPaddlePrice($sub->items()->value('price_id'));
        if (! $plan) {
            Log::warning('Paddle subscription has an unknown price', ['subscription' => $sub->paddle_id]);

            return;
        }
        // A paid subscription replaces any comp.
        $this->setPlan($container, $plan, [
            'billing_account_id' => $sub->billable_id, 'billing_state' => null, 'comped_plan_id' => null, 'comped_until' => null,
        ]);
        // Every Paddle event re-applies an active subscription: tell the admins once, the first time.
        if (Cache::add("platform-event:subscription.created:paddle:{$sub->paddle_id}", true, now()->addDays(400))) {
            PlatformEvents::fire('subscription.created', $this->summary($container, $sub, "{$plan->name} (paddle)"));
        }
    }

    private function pastDue(Container $container, Subscription $sub): void
    {
        if ($container->billing_state !== 'past_due') {
            $container->forceFill(['billing_state' => 'past_due'])->save();
            PlatformEvents::fire('subscription.past_due', $this->summary($container, $sub, 'payment is past due'));
        }
    }

    private function end(Container $container, Subscription $sub): void
    {
        // A late event for an older subscription must not end the one the container now has.
        $newer = Subscription::where('type', $sub->type)->where('id', '!=', $sub->id)->whereIn('status', ['active', 'trialing', 'past_due'])->exists();
        if ($newer) {
            return;
        }
        // Idempotent: billing:sync re-applies ended subscriptions. A comp granted after the end
        // stands on its own, and a container already back on the default plan needs nothing.
        $default = Plan::default();
        if ($container->comped_plan_id || ($container->plan_id === $default->id && $container->billing_state === null)) {
            return;
        }
        $this->setPlan($container, $default, ['billing_state' => null]);
        PlatformEvents::fire('subscription.canceled', $this->summary($container, $sub, $sub->status === 'paused' ? 'paused after failed payments' : 'canceled'));
        app(PlanNotices::class)->movedToFree($container, $sub->status === 'paused' ? 'unpaid' : 'subscription_ended');
    }

    private function setPlan(Container $container, Plan $plan, array $extra): void
    {
        app(ContainerPlans::class)->assign($container, $plan, $extra);
    }

    private function summary(Container $container, Subscription $sub, string $what): array
    {
        return [
            'workspace' => $container->workspace->name,
            'container' => $container->name,
            'subscription' => $sub->paddle_id,
            'summary' => "{$container->workspace->name} / {$container->name}: {$what}",
        ];
    }
}
