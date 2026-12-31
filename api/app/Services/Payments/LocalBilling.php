<?php

namespace App\Services\Payments;

use App\Models\Coupon;
use App\Models\GatewayInvoice;
use App\Models\GatewayPaymentAttempt;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Models\Workspace;
use App\Notifications\InvoiceIssued;
use App\Notifications\InvoiceOverdue;
use App\Notifications\PaymentReceived;
use App\Services\Billing\Coupons;
use App\Services\Billing\PlanNotices;
use App\Services\Billing\WorkspacePlans;
use App\Services\Payments\Gateways\StripeGateway;
use App\Support\BillingPeriods;
use App\Support\Money;
use App\Support\PlatformEvents;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Billing for every gateway except Paddle: subscriptions, invoices and the payments that pay them.
 * Nothing is marked paid until the gateway confirms it server to server, for the invoice's exact amount.
 */
class LocalBilling
{
    public function __construct(
        private readonly GatewayRegistry $registry,
        private readonly WorkspacePlans $plans,
        private readonly Coupons $coupons,
    ) {}

    /**
     * Start a prepaid taka subscription: a pending subscription, its first invoice, and a redirect to pay it.
     * A coupon comes off that first invoice only: the subscription keeps the plan's price, which renewals bill.
     */
    public function checkoutTaka(Workspace $workspace, Plan $plan, string $interval, string $gateway, Payer $payer, ?Coupon $coupon = null): string
    {
        $this->assertUsable($gateway, 'BDT');
        $amount = $plan->bdtPrice($interval);
        if (! $amount) {
            throw ValidationException::withMessages(['plan' => "{$plan->name} has no taka price for this interval."]);
        }
        $discount = $coupon ? $this->coupons->discount($coupon, $amount, 'BDT') : 0;

        $attempt = DB::transaction(function () use ($workspace, $plan, $interval, $gateway, $amount, $coupon, $discount) {
            $this->voidPending($workspace);
            $sub = GatewaySubscription::create([
                'workspace_id' => $workspace->id, 'plan_id' => $plan->id,
                'interval' => $interval, 'gateway' => $gateway, 'currency' => 'BDT', 'amount_minor' => $amount, 'status' => 'pending',
            ]);
            $invoice = $this->invoiceFor($sub, $plan, $interval, $amount - $discount, now(), now(), $coupon?->code, $discount);
            if ($coupon) {
                $this->coupons->reserve($coupon, $workspace, $gateway, 'BDT', $amount, $discount, [
                    'gateway_subscription_id' => $sub->id, 'gateway_invoice_id' => $invoice->id,
                ]);
            }

            return $this->newAttempt($invoice, $gateway);
        });

        return $this->registry->redirect($gateway)->start($attempt, $payer, $this->returnUrl($attempt));
    }

    /**
     * An admin bills an account's plan by invoice: a pending subscription and an open taka invoice the customer
     * pays from their Billing page with any taka gateway. Paying it activates the plan, like a checkout.
     */
    public function issueManual(Workspace $workspace, Plan $plan, string $interval, int $dueDays, bool $notify = true): GatewayInvoice
    {
        $gateway = $this->registry->enabledFor('BDT')[0] ?? null;
        if (! $gateway) {
            throw ValidationException::withMessages(['plan' => 'No taka payment gateway is switched on, so there is no way for the customer to pay this invoice.']);
        }
        $amount = $plan->bdtPrice($interval);
        if (! $amount) {
            throw ValidationException::withMessages(['plan' => "{$plan->name} has no taka price for this interval."]);
        }
        if ($workspace->isPaying()) {
            throw ValidationException::withMessages(['plan' => 'This customer already has a subscription. Change its plan instead.']);
        }

        $invoice = DB::transaction(function () use ($workspace, $plan, $interval, $gateway, $amount, $dueDays) {
            $this->voidPending($workspace);
            $sub = GatewaySubscription::create([
                'workspace_id' => $workspace->id, 'plan_id' => $plan->id,
                'interval' => $interval, 'gateway' => $gateway, 'currency' => 'BDT', 'amount_minor' => $amount, 'status' => 'pending',
            ]);

            return $this->invoiceFor($sub, $plan, $interval, $amount, now(), now()->addDays($dueDays));
        });
        $invoice->loadMissing('workspace');
        if ($notify) {
            Notification::send($this->billingContacts($invoice), new InvoiceIssued($invoice));
        }

        return $invoice;
    }

    /** Start a Stripe subscription through Checkout; the webhook activates it. A coupon comes off its first invoice only. */
    public function checkoutStripe(Workspace $workspace, Plan $plan, string $interval, string $email, ?Coupon $coupon = null): string
    {
        $this->assertUsable('stripe', 'USD');
        $amount = $plan->activePrice($interval)?->amount_cents;
        if (! $amount) {
            throw ValidationException::withMessages(['plan' => "{$plan->name} has no price for this interval."]);
        }
        $discount = $coupon ? $this->coupons->discount($coupon, $amount, 'USD') : 0;
        $sub = DB::transaction(function () use ($workspace, $plan, $interval, $amount) {
            $this->voidPending($workspace);

            return GatewaySubscription::create([
                'workspace_id' => $workspace->id, 'plan_id' => $plan->id,
                'interval' => $interval, 'gateway' => 'stripe', 'currency' => 'USD', 'amount_minor' => $amount, 'status' => 'pending',
            ]);
        });
        $back = rtrim(config('platform.frontend_url'), '/').'/app/billing';
        $stripe = app(StripeGateway::class);
        $stripeCoupon = null;
        if ($coupon) {
            $stripeCoupon = $stripe->createOneTimeCoupon($coupon->code, $discount);
            $this->coupons->reserve($coupon, $workspace, 'stripe', 'USD', $amount, $discount, [
                'gateway_subscription_id' => $sub->id, 'external_id' => $stripeCoupon,
            ]);
        }

        return $stripe->checkout($sub, $email, "{$back}?payment=paid", "{$back}?payment=canceled", $stripeCoupon);
    }

    /** Pay an open invoice with any enabled gateway of its currency. */
    public function payInvoice(GatewayInvoice $invoice, string $gateway, Payer $payer): string
    {
        abort_unless($invoice->status === 'open', 409, 'This invoice is not open.');
        $this->assertUsable($gateway, $invoice->currency);
        $attempt = $this->newAttempt($invoice, $gateway);

        return $this->registry->redirect($gateway)->start($attempt, $payer, $this->returnUrl($attempt));
    }

    /** Verify an attempt with its gateway and apply the result. Safe to call any number of times. */
    public function complete(GatewayPaymentAttempt $attempt, array $params): GatewayPaymentAttempt
    {
        $attempt = $attempt->fresh();
        if ($attempt->status === 'paid') {
            return $attempt;
        }
        // Ask the gateway before taking any lock: its calls can take seconds, and asking twice is harmless.
        $result = $this->registry->redirect($attempt->gateway)->verify($attempt, $params);

        return DB::transaction(function () use ($attempt, $result) {
            $attempt = GatewayPaymentAttempt::lockForUpdate()->findOrFail($attempt->id);
            if ($attempt->status === 'paid') {
                return $attempt;
            }
            // Same lock order as the renewal run (subscription, then invoices), so the two never deadlock.
            $subscriptionId = GatewayInvoice::whereKey($attempt->gateway_invoice_id)->value('gateway_subscription_id');
            GatewaySubscription::whereKey($subscriptionId)->lockForUpdate()->first();
            $invoice = GatewayInvoice::lockForUpdate()->findOrFail($attempt->gateway_invoice_id);

            if ($result->status === 'paid'
                && ($result->amountMinor !== $invoice->amount_minor || strtoupper((string) $result->currency) !== $invoice->currency)) {
                Log::warning('Gateway payment amount does not match its invoice', [
                    'attempt' => $attempt->tran_id, 'expected' => $invoice->amount_minor, 'got' => $result->amountMinor, 'currency' => $result->currency,
                ]);
                $result = new VerifiedPayment('failed', $result->amountMinor, $result->currency, $result->reference, $result->raw, 'amount_mismatch');
            }

            $attempt->fill([
                'status' => match ($result->status) {
                    'paid' => 'paid', 'canceled' => 'canceled', 'pending' => 'started', default => 'failed',
                },
                'reference' => $result->reference ?? $attempt->reference,
                'failure_reason' => $result->status === 'paid' ? null : $result->reason,
                'response' => $result->raw,
            ])->save();

            if ($result->status === 'paid') {
                $this->paid($invoice, $attempt);
            }

            return $attempt;
        });
    }

    /** Apply a paid invoice to its subscription and account. */
    public function applyPaidInvoice(GatewayInvoice $invoice): void
    {
        $sub = $invoice->subscription;
        $refused = $sub ? $this->refusal($sub) : 'its subscription is gone';
        if ($refused) {
            if ($sub?->status === 'pending') {
                $this->end($sub, 'canceled', $refused);
            }
            $invoice->forceFill(['status' => 'paid_late'])->save();
            $this->orphaned($invoice, "paid, but not applied: {$refused}");

            return;
        }

        $started = $sub->status === 'pending';
        $sub->forceFill([
            'status' => 'active',
            'plan_id' => $invoice->plan_id,
            'interval' => $invoice->interval,
            // The plan's price: a coupon took its discount off this invoice only.
            'amount_minor' => $invoice->amount_minor + $invoice->discount_minor,
            'current_period_start' => $sub->status === 'pending' ? $invoice->period_start : ($sub->current_period_start ?? $invoice->period_start),
            'current_period_end' => $invoice->period_end,
            'grace_ends_at' => null,
        ])->save();
        $this->syncPlan($sub, replaceComp: true);
        $this->coupons->markRedeemed($sub, $invoice);
        if ($started) {
            // The first payment starts it; renewals do not.
            $plan = $sub->plan()->value('name') ?? 'a plan';
            PlatformEvents::fire('subscription.created', $this->summary($sub, "{$plan}, ".Money::format($invoice->amount_minor, $invoice->currency)." for {$invoice->interval}"));
        }
    }

    /**
     * Why this subscription may not be (or stay) the one paying for its account, or null when it may.
     * An account is paid for by one subscription at a time: Paddle's or one gateway subscription.
     */
    public function refusal(GatewaySubscription $sub): ?string
    {
        if (in_array($sub->status, ['ended', 'canceled'], true)) {
            return 'its subscription had already ended';
        }
        $workspace = Workspace::withTrashed()->find($sub->workspace_id);
        if (! $workspace || $workspace->trashed()) {
            return 'its account was deleted';
        }
        if ($workspace->liveSubscription()) {
            return 'the account already pays through Paddle';
        }
        if ($workspace->gatewaySubscriptions()->whereIn('status', GatewaySubscription::LIVE)->whereKeyNot($sub->id)->exists()) {
            return 'the account already has another paying subscription';
        }

        return null;
    }

    /**
     * Put the account on the plan of the paid invoice covering now, once that period has started.
     * A payment replaces a comp; the hourly renewal run leaves a comp alone.
     */
    public function syncPlan(GatewaySubscription $sub, bool $replaceComp = false): void
    {
        $current = $sub->invoices()->whereIn('status', ['paid'])->where('period_start', '<=', now())
            ->latest('period_start')->first();
        $workspace = $sub->workspace;
        if (! $current || ! $workspace || $workspace->trashed() || ($workspace->comped_plan_id && ! $replaceComp)) {
            return;
        }
        if ($current->period_start->lte(now()) && $sub->current_period_start?->lt($current->period_start)) {
            $sub->forceFill(['current_period_start' => $current->period_start])->save();
        }
        $this->plans->assign($workspace, $current->plan, [
            'billing_state' => null, 'comped_plan_id' => null, 'comped_until' => null,
        ]);
    }

    /** Issue the invoice for the next period, with any scheduled plan change. Null when there is nothing to bill. */
    public function issueRenewal(GatewaySubscription $sub): ?GatewayInvoice
    {
        $start = $sub->current_period_end;
        if ($sub->cancel_at_period_end || ! $start
            || $sub->invoices()->where('status', '!=', 'void')->where('period_start', '>=', $start)->exists()) {
            return null;
        }
        $plan = $sub->scheduledPlan ?? $sub->plan;
        $interval = $sub->scheduled_interval ?? $sub->interval;
        $amount = $plan->bdtPrice($interval);
        if (! $amount) {
            // The plan lost its taka price (or became free): end the subscription with this period.
            Log::warning('Taka renewal has no price; ending at period end', ['subscription' => $sub->id, 'plan' => $plan->code]);
            $sub->update(['cancel_at_period_end' => true, 'scheduled_plan_id' => null, 'scheduled_interval' => null]);

            return null;
        }

        $invoice = DB::transaction(function () use ($sub, $plan, $interval, $amount, $start) {
            $invoice = $this->invoiceFor($sub, $plan, $interval, $amount, $start, $start);
            $sub->update(['scheduled_plan_id' => null, 'scheduled_interval' => null]);

            return $invoice;
        });
        $invoice->loadMissing('workspace');
        Notification::send($this->billingContacts($invoice), new InvoiceIssued($invoice));

        return $invoice;
    }

    /** A taka plan change takes effect at the next renewal; the free plan means ending at period end. */
    public function scheduleChange(GatewaySubscription $sub, Plan $plan, ?string $interval): void
    {
        if ($plan->isFree()) {
            $this->cancelAtPeriodEnd($sub, true);

            return;
        }
        $interval ??= $sub->interval;
        if (! $plan->bdtPrice($interval)) {
            throw ValidationException::withMessages(['plan' => "{$plan->name} has no taka price for this interval."]);
        }
        $same = $plan->id === $sub->plan_id && $interval === $sub->interval;
        $sub->update([
            'scheduled_plan_id' => $same ? null : $plan->id,
            'scheduled_interval' => $same ? null : $interval,
            'cancel_at_period_end' => false,
        ]);
        // An invoice already issued for the next period is replaced by one on the new plan.
        $next = $sub->invoices()->where('status', 'open')->where('period_start', '>=', $sub->current_period_end)->first();
        if ($next) {
            $next->update(['status' => 'void']);
            $this->issueRenewal($sub->refresh());
        }
    }

    public function cancelAtPeriodEnd(GatewaySubscription $sub, bool $cancel): void
    {
        $sub->update(['cancel_at_period_end' => $cancel, 'scheduled_plan_id' => null, 'scheduled_interval' => null]);
        if ($cancel) {
            $sub->invoices()->where('status', 'open')->where('period_start', '>=', $sub->current_period_end)->update(['status' => 'void']);
        }
    }

    /**
     * The period ended unpaid: keep the plan through the grace days, then end.
     * Only applies to the row as it is now: a renewal paid meanwhile (a stale copy here) wins. False when nothing changed.
     */
    public function markPastDue(GatewaySubscription $sub): bool
    {
        $claimed = GatewaySubscription::whereKey($sub->id)->where('status', 'active')->where('current_period_end', '<=', now())
            ->update(['status' => 'past_due', 'grace_ends_at' => $sub->current_period_end->copy()->addDays((int) config('payments.grace_days', 7))]);
        if (! $claimed) {
            return false;
        }
        $sub->refresh();
        // Canceled near the end and resumed after it: no renewal invoice was ever issued.
        $this->issueRenewal($sub);
        $workspace = $sub->workspace;
        if ($workspace && ! $workspace->trashed() && ! $this->otherLive($sub)) {
            $workspace->forceFill(['billing_state' => 'past_due'])->save();
        }
        $invoice = $sub->invoices()->where('status', 'open')->latest('id')->first();
        if ($invoice) {
            $invoice->loadMissing('workspace');
            Notification::send($this->billingContacts($invoice), new InvoiceOverdue($invoice, $sub->grace_ends_at));
        }
        PlatformEvents::fire('subscription.past_due', $this->summary($sub, 'taka renewal unpaid'));

        return true;
    }

    /**
     * Stop billing: void open invoices and return the account to the default plan (unless comped, or another subscription pays).
     * $onlyIf narrows the update to the row's current state (e.g. still past due), so a stale copy cannot end a renewed subscription.
     */
    public function end(GatewaySubscription $sub, string $status, string $why, ?\Closure $onlyIf = null): bool
    {
        $wasLive = $sub->isLive();
        $movedToFree = false;
        $ended = DB::transaction(function () use ($sub, $status, $wasLive, $onlyIf, &$movedToFree) {
            $query = GatewaySubscription::whereKey($sub->id);
            if ($onlyIf) {
                $onlyIf($query);
            }
            if (! $query->update(['status' => $status, 'ended_at' => now(), 'grace_ends_at' => null])) {
                return false;
            }
            $sub->refresh();
            $sub->invoices()->where('status', 'open')->update(['status' => 'void']);
            $workspace = $sub->workspace;
            // Only a subscription that was paying for the account decides its plan; an unpaid checkout never did.
            if ($wasLive && $workspace && ! $workspace->trashed() && ! $workspace->comped_plan_id && ! $this->otherLive($sub)) {
                $this->plans->assign($workspace, Plan::default(), ['billing_state' => null]);
                $movedToFree = true;
            }

            return true;
        });
        if ($ended && $wasLive) {
            PlatformEvents::fire('subscription.canceled', $this->summary($sub, $why));
        }
        if ($movedToFree) {
            app(PlanNotices::class)->movedToFree($sub->workspace, $status === 'ended' ? 'unpaid' : 'subscription_ended');
        }

        return $ended;
    }

    private function summary(GatewaySubscription $sub, string $what): array
    {
        $sub->loadMissing('workspace');
        $workspace = $sub->workspace?->name ?? 'deleted workspace';

        return [
            'workspace' => $workspace, 'gateway' => $sub->gateway,
            'summary' => "{$workspace}: {$what} ({$sub->gateway})",
        ];
    }

    /** Whether another subscription pays for this subscription's account (Paddle or another gateway). */
    private function otherLive(GatewaySubscription $sub): bool
    {
        $workspace = $sub->workspace;

        return $workspace && ($workspace->liveSubscription()
            || $workspace->gatewaySubscriptions()->whereIn('status', GatewaySubscription::LIVE)->whereKeyNot($sub->id)->exists());
    }

    public function returnUrl(GatewayPaymentAttempt $attempt): string
    {
        return url("payments/return/{$attempt->tran_id}");
    }

    private function paid(GatewayInvoice $invoice, GatewayPaymentAttempt $attempt): void
    {
        if ($invoice->status !== 'open') {
            // Already paid by another attempt, or voided: the customer paid twice or too late.
            $this->orphaned($invoice, "an extra payment ({$attempt->gateway} {$attempt->reference}) for a {$invoice->status} invoice", $attempt);

            return;
        }
        $invoice->forceFill([
            'status' => 'paid', 'paid_at' => now(), 'paid_gateway' => $attempt->gateway, 'reference' => $attempt->reference,
        ])->save();
        $this->applyPaidInvoice($invoice);
        if ($invoice->status !== 'paid') {
            return;
        }

        $invoice->loadMissing('workspace');
        Notification::send($this->billingContacts($invoice), new PaymentReceived($invoice));
        PlatformEvents::fire('transaction.completed', [
            'workspace' => $invoice->workspace->name, 'invoice' => $invoice->number, 'gateway' => $attempt->gateway,
            'summary' => "{$invoice->workspace->name}: ".Money::format($invoice->amount_minor, $invoice->currency)." via {$attempt->gateway}",
        ]);
    }

    /** Money arrived that nothing will use: mark the invoice paid late and tell the admins to refund it. */
    public function orphaned(GatewayInvoice $invoice, string $what, ?GatewayPaymentAttempt $attempt = null): void
    {
        if (in_array($invoice->status, ['open', 'void'], true)) {
            $invoice->forceFill([
                'status' => 'paid_late', 'paid_at' => $invoice->paid_at ?? now(),
                'paid_gateway' => $invoice->paid_gateway ?? $attempt?->gateway, 'reference' => $invoice->reference ?? $attempt?->reference,
            ])->save();
        }
        $invoice->loadMissing('workspace');
        $workspace = $invoice->workspace?->name ?? 'deleted workspace';
        PlatformEvents::fire('payment.orphaned', [
            'workspace' => $workspace, 'invoice' => $invoice->number,
            'summary' => "{$workspace} / {$invoice->number}: {$what}. Refund it from the gateway's portal.",
        ]);
    }

    /** Owners and billing members of the invoice's workspace. */
    public function billingContacts(GatewayInvoice $invoice)
    {
        return $invoice->workspace?->billingContacts() ?? collect();
    }

    private function assertUsable(string $gateway, string $currency): void
    {
        if (! $this->registry->enabled($gateway) || $this->registry->get($gateway)->currency() !== $currency) {
            throw ValidationException::withMessages(['gateway' => 'This payment method is not available.']);
        }
    }

    private function voidPending(Workspace $workspace): void
    {
        $pending = $workspace->gatewaySubscriptions()->where('status', 'pending')->get();
        foreach ($pending as $sub) {
            $sub->update(['status' => 'canceled', 'ended_at' => now()]);
            $sub->invoices()->where('status', 'open')->update(['status' => 'void']);
        }
    }

    /** $amount is what the invoice asks for: the price less $discount, when a coupon ($couponCode) took one off. */
    private function invoiceFor(GatewaySubscription $sub, Plan $plan, string $interval, int $amount, \DateTimeInterface $start, \DateTimeInterface $due, ?string $couponCode = null, int $discount = 0): GatewayInvoice
    {
        $start = Carbon::instance($start);

        return GatewayInvoice::create([
            'gateway_subscription_id' => $sub->id, 'workspace_id' => $sub->workspace_id,
            'plan_id' => $plan->id, 'interval' => $interval, 'currency' => $sub->currency, 'amount_minor' => $amount, 'status' => 'open',
            'coupon_code' => $couponCode, 'discount_minor' => $discount,
            'period_start' => $start, 'period_end' => $start->copy()->addMonthsNoOverflow(BillingPeriods::months($interval)),
            'due_at' => $due,
        ]);
    }

    private function newAttempt(GatewayInvoice $invoice, string $gateway): GatewayPaymentAttempt
    {
        return GatewayPaymentAttempt::create([
            'gateway_invoice_id' => $invoice->id, 'gateway' => $gateway, 'tran_id' => GatewayPaymentAttempt::newTranId($gateway),
        ]);
    }
}
