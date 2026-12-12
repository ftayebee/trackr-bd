<?php

namespace App\Services\Billing;

use App\Models\Container;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Services\Payments\Gateways\StripeGateway;
use App\Services\Payments\LocalBilling;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Laravel\Paddle\Cashier;

/**
 * Checkout parameters and every change to a container's subscription, for customers and admins.
 * Changes are sent to Paddle first; the container follows the subscription's new state at once
 * (the webhook that follows confirms it).
 */
class SubscriptionManager
{
    /** Downgrades are swapped this long before the renewal, so the renewal bills the new price. */
    public const SCHEDULE_LEAD_MINUTES = 60;

    public function __construct(private readonly BillingAccounts $accounts, private readonly SubscriptionMapper $mapper) {}

    /** What Paddle.js needs to open a checkout for this container. */
    public function checkout(Container $container, Plan $plan, string $interval): array
    {
        $price = $this->priceFor($plan, $interval);
        $account = $this->accounts->forWorkspace($container->workspace);
        $customer = $account->createAsCustomer();

        return [
            'client_token' => (string) config('cashier.client_side_token'),
            'environment' => config('cashier.sandbox') ? 'sandbox' : 'production',
            'price_id' => $price->paddle_price_id,
            'customer_id' => $customer->paddle_id,
            'email' => $account->email,
            'custom_data' => [
                'workspace_id' => $container->workspace_id,
                'container_id' => $container->id,
                'plan_id' => $plan->id,
                'subscription_type' => $container->subscriptionType(),
            ],
        ];
    }

    /**
     * Move a subscription to another plan or interval. "auto" (customers) upgrades now with
     * proration and schedules downgrades for the period end; admins choose "now" or "next_period".
     * Returns "changed", "scheduled" or "canceled" (moving to Free cancels at period end).
     */
    public function change(Subscription $sub, Container $container, Plan $plan, ?string $interval, string $mode = 'auto'): string
    {
        if ($plan->isFree()) {
            $this->cancel($sub, $container, now: false);

            return 'canceled';
        }

        $target = $this->priceFor($plan, (string) $interval);
        $current = $sub->planPrice();
        if ($current && $current->paddle_price_id === $target->paddle_price_id) {
            throw ValidationException::withMessages(['plan' => 'This container is already on that plan and interval.']);
        }
        if ($sub->ends_at && $sub->ends_at->isFuture()) {
            $sub->stopCancelation();
        }

        $upgrade = ! $current || $target->monthlyCents() > $current->monthlyCents();
        if ($mode === 'auto' && ! $upgrade) {
            $next = $sub->next_billed_at ?? $this->nextBilledAt($sub);
            $sub->forceFill([
                'scheduled_price_id' => $target->paddle_price_id,
                'scheduled_for' => $next->copy()->subMinutes(self::SCHEDULE_LEAD_MINUTES),
            ])->save();

            return 'scheduled';
        }

        if ($mode === 'next_period') {
            $sub->prorate()->swap($target->paddle_price_id);
        } else {
            $sub->swapAndInvoice($target->paddle_price_id);
        }
        $sub->forceFill(['scheduled_price_id' => null, 'scheduled_for' => null])->save();
        $this->mapper->map($container, $sub->refresh());

        return 'changed';
    }

    /** Swap a due downgrade: no proration, the next bill is the new price. */
    public function applyScheduled(Subscription $sub): void
    {
        $container = Container::find($sub->containerId());
        $sub->setProrationBehavior('full_next_billing_period')->swap($sub->scheduled_price_id);
        $sub->forceFill(['scheduled_price_id' => null, 'scheduled_for' => null])->save();
        if ($container) {
            $this->mapper->map($container, $sub->refresh());
        }
    }

    public function cancel(Subscription $sub, Container $container, bool $now): void
    {
        $now ? $sub->cancelNow() : $sub->cancel();
        $sub->forceFill(['scheduled_price_id' => null, 'scheduled_for' => null])->save();
        $this->mapper->map($container, $sub->refresh());
    }

    /** Before a container is deleted (by its owner or an admin): billing stops now, without a refund. Throws if Paddle fails. */
    public function stopBillingForDeletion(Container $container): void
    {
        if ($sub = $container->liveSubscription()) {
            $this->cancel($sub, $container, now: true);
        }
        foreach ($container->gatewaySubscriptions()->whereIn('status', ['pending', 'active', 'past_due'])->get() as $local) {
            if ($local->gateway === 'stripe' && $local->external_id) {
                app(StripeGateway::class)->cancelNow($local->external_id);
            }
            app(LocalBilling::class)->end($local, 'canceled', 'container deleted');
        }
    }

    public function undoCancel(Subscription $sub): void
    {
        if (! $sub->ends_at || ! $sub->ends_at->isFuture()) {
            throw ValidationException::withMessages(['subscription' => 'There is no scheduled cancellation to undo.']);
        }
        $sub->stopCancelation();
    }

    public function priceFor(Plan $plan, string $interval): PlanPrice
    {
        $price = $plan->isFree() || $plan->retired_at ? null : $plan->activePrice($interval);
        if (! $price?->paddle_price_id) {
            throw ValidationException::withMessages(['plan' => "{$plan->name} is not available ".($interval === 'year' ? 'annually' : 'monthly').'.']);
        }

        return $price;
    }

    private function nextBilledAt(Subscription $sub): CarbonInterface
    {
        $next = Cashier::api('GET', "subscriptions/{$sub->paddle_id}")['data']['next_billed_at'] ?? null;
        $at = $next ? Carbon::parse($next)->utc() : now()->addMonth();
        $sub->forceFill(['next_billed_at' => $at])->save();

        return $at;
    }
}
