<?php

namespace App\Services\Billing;

use App\Models\Coupon;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Services\Payments\Gateways\StripeGateway;
use App\Services\Payments\LocalBilling;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Laravel\Paddle\Cashier;

/**
 * Checkout parameters and every change to an account's subscription, for customers and admins.
 * Changes are sent to Paddle first; the account follows the subscription's new state at once
 * (the webhook that follows confirms it).
 */
class SubscriptionManager
{
    /** Downgrades are swapped this long before the renewal, so the renewal bills the new price. */
    public const SCHEDULE_LEAD_MINUTES = 60;

    public function __construct(
        private readonly BillingAccounts $accounts,
        private readonly SubscriptionMapper $mapper,
        private readonly Coupons $coupons,
        private readonly PaddleClient $paddle,
    ) {}

    /**
     * What Paddle.js needs to open a checkout for this account. A coupon becomes a Paddle discount made for this
     * checkout: it applies to the first bill only (recur: false), once, and for this price.
     */
    public function checkout(Workspace $workspace, Plan $plan, string $interval, ?Coupon $coupon = null): array
    {
        $price = $this->priceFor($plan, $interval);
        $discountMinor = $coupon ? $this->coupons->discount($coupon, (int) $price->amount_cents, 'USD') : 0;
        $account = $this->accounts->forWorkspace($workspace);
        $customer = $account->createAsCustomer();
        $discountId = null;
        if ($coupon) {
            $discountId = $this->paddle->createDiscount([
                'description' => "Coupon {$coupon->code}: {$workspace->name}",
                'enabled_for_checkout' => true,
                'recur' => false,
                'usage_limit' => 1,
                'expires_at' => now()->addDay()->toIso8601ZuluString(),
                'restrict_to' => [$price->paddle_price_id],
                ...($coupon->type === 'percent'
                    ? ['type' => 'percentage', 'amount' => (string) $coupon->value]
                    : ['type' => 'flat', 'amount' => (string) $coupon->value, 'currency_code' => 'USD']),
            ])['id'] ?? throw new PaddleException('Paddle did not return the discount.');
            $this->coupons->reserve($coupon, $workspace, 'paddle', 'USD', (int) $price->amount_cents, $discountMinor, ['external_id' => $discountId]);
        }

        return [
            'discount_id' => $discountId,
            'client_token' => (string) config('cashier.client_side_token'),
            'environment' => config('cashier.sandbox') ? 'sandbox' : 'production',
            'price_id' => $price->paddle_price_id,
            'customer_id' => $customer->paddle_id,
            'email' => $account->email,
            'custom_data' => [
                'workspace_id' => $workspace->id,
                'plan_id' => $plan->id,
                'subscription_type' => $workspace->subscriptionType(),
            ],
        ];
    }

    /**
     * Move a subscription to another plan or interval. "auto" (customers) upgrades now with
     * proration and schedules downgrades for the period end; admins choose "now" or "next_period".
     * Returns "changed", "scheduled" or "canceled" (moving to Free cancels at period end).
     */
    public function change(Subscription $sub, Workspace $workspace, Plan $plan, ?string $interval, string $mode = 'auto'): string
    {
        if ($plan->isFree()) {
            $this->cancel($sub, $workspace, now: false);

            return 'canceled';
        }

        $target = $this->priceFor($plan, (string) $interval);
        $current = $sub->planPrice();
        if ($current && $current->paddle_price_id === $target->paddle_price_id) {
            throw ValidationException::withMessages(['plan' => 'This account is already on that plan and interval.']);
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
        $this->mapper->map($workspace, $sub->refresh());

        return 'changed';
    }

    /** Swap a due downgrade: no proration, the next bill is the new price. */
    public function applyScheduled(Subscription $sub): void
    {
        $workspace = Workspace::find($sub->workspaceId());
        $sub->setProrationBehavior('full_next_billing_period')->swap($sub->scheduled_price_id);
        $sub->forceFill(['scheduled_price_id' => null, 'scheduled_for' => null])->save();
        if ($workspace) {
            $this->mapper->map($workspace, $sub->refresh());
        }
    }

    public function cancel(Subscription $sub, Workspace $workspace, bool $now): void
    {
        $now ? $sub->cancelNow() : $sub->cancel();
        $sub->forceFill(['scheduled_price_id' => null, 'scheduled_for' => null])->save();
        $this->mapper->map($workspace, $sub->refresh());
    }

    /** Before an account is deleted (by an admin): billing stops now, without a refund. Throws if Paddle fails. */
    public function stopBillingForDeletion(Workspace $workspace): void
    {
        if ($sub = $workspace->liveSubscription()) {
            $this->cancel($sub, $workspace, now: true);
        }
        foreach ($workspace->gatewaySubscriptions()->whereIn('status', ['pending', 'active', 'past_due'])->get() as $local) {
            if ($local->gateway === 'stripe' && $local->external_id) {
                app(StripeGateway::class)->cancelNow($local->external_id);
            }
            app(LocalBilling::class)->end($local, 'canceled', 'account deleted');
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
