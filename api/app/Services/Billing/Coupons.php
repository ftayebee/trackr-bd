<?php

namespace App\Services\Billing;

use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\GatewayInvoice;
use App\Models\GatewaySubscription;
use App\Models\Subscription;
use App\Models\Workspace;
use Illuminate\Validation\ValidationException;

/**
 * Coupon codes at checkout. A code discounts the first payment of a new subscription and nothing after it:
 * the subscription keeps the plan's price, so every renewal is billed in full.
 */
class Coupons
{
    /** The coupon behind a code this account may use now. Anything else is a validation error on "coupon". */
    public function resolve(string $code, Workspace $workspace): Coupon
    {
        $coupon = Coupon::where('code', Coupon::normalize($code))->first();
        if (! $coupon || ! $coupon->active || $coupon->starts_at?->isFuture()) {
            $this->refuse('This coupon code is not valid.');
        }
        if ($coupon->expires_at?->isPast()) {
            $this->refuse('This coupon code has expired.');
        }
        if ($coupon->redeemed()->where('workspace_id', $workspace->id)->exists()) {
            $this->refuse('Your account has already used this coupon code.');
        }
        // Counted when the payment arrives, so checkouts started at the same moment can go a little over the limit.
        if ($coupon->max_redemptions !== null && $coupon->redeemed()->count() >= $coupon->max_redemptions) {
            $this->refuse('This coupon code has been used up.');
        }
        if ($coupon->new_customers_only && $this->hasPaidBefore($workspace)) {
            $this->refuse('This coupon code is for a first payment only, and your account has paid before.');
        }

        return $coupon;
    }

    /**
     * What the coupon takes off a first payment of this amount, in minor units. Refused when the code is for
     * another currency, or when it would leave nothing to pay.
     */
    public function discount(Coupon $coupon, int $amountMinor, string $currency): int
    {
        if ($coupon->type === 'fixed' && $coupon->currency !== $currency) {
            $this->refuse($coupon->currency === 'BDT'
                ? 'This coupon code works with taka payments only.'
                : 'This coupon code works with card payments in USD only.');
        }
        $discount = $coupon->discountFor($amountMinor, $currency);
        if ($discount <= 0 || $discount >= $amountMinor) {
            $this->refuse('This coupon code cannot be used with this plan and billing period.');
        }

        return $discount;
    }

    /**
     * A checkout started with the code. The account's unpaid use of the same code, from a checkout it left, is replaced.
     *
     * @param  array{gateway_subscription_id?: int, gateway_invoice_id?: int, external_id?: string}  $links
     */
    public function reserve(Coupon $coupon, Workspace $workspace, string $gateway, string $currency, int $fullMinor, int $discountMinor, array $links = []): CouponRedemption
    {
        return CouponRedemption::updateOrCreate(
            ['coupon_id' => $coupon->id, 'workspace_id' => $workspace->id],
            [
                'gateway' => $gateway, 'currency' => $currency, 'full_minor' => $fullMinor, 'discount_minor' => $discountMinor,
                'gateway_subscription_id' => $links['gateway_subscription_id'] ?? null,
                'gateway_invoice_id' => $links['gateway_invoice_id'] ?? null,
                'external_id' => $links['external_id'] ?? null,
                'redeemed_at' => null,
            ],
        );
    }

    /**
     * The first payment of a gateway subscription arrived: a code its checkout used is now redeemed.
     * Stripe's invoice is recorded after the charge, so the code is noted on it here.
     */
    public function markRedeemed(GatewaySubscription $sub, GatewayInvoice $invoice): void
    {
        $redemption = CouponRedemption::whereNull('redeemed_at')->where('gateway_subscription_id', $sub->id)->first();
        if (! $redemption || ($redemption->gateway_invoice_id && $redemption->gateway_invoice_id !== $invoice->id)) {
            return;
        }
        $redemption->update(['redeemed_at' => now(), 'gateway_invoice_id' => $invoice->id]);
        if (! $invoice->coupon_code) {
            $invoice->forceFill(['coupon_code' => $redemption->coupon->code, 'discount_minor' => $redemption->discount_minor])->save();
        }
    }

    /** Paddle started a subscription with the discount made for a checkout: that checkout's code is now redeemed. */
    public function markRedeemedByPaddle(Subscription $sub, ?string $discountId): void
    {
        if (! $discountId) {
            return;
        }
        CouponRedemption::whereNull('redeemed_at')->where('gateway', 'paddle')->where('external_id', $discountId)
            ->where('workspace_id', $sub->workspaceId())
            ->update(['redeemed_at' => now()]);
    }

    /** Whether the account ever paid for a plan, through any gateway. */
    private function hasPaidBefore(Workspace $workspace): bool
    {
        return GatewayInvoice::where('workspace_id', $workspace->id)->where('status', 'paid')->exists()
            || Subscription::where('type', $workspace->subscriptionType())->exists();
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['coupon' => $message]);
    }
}
