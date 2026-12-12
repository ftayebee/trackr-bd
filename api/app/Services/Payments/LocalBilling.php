<?php

namespace App\Services\Payments;

use App\Models\Container;
use App\Models\GatewayInvoice;
use App\Models\GatewayPaymentAttempt;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Notifications\InvoiceIssued;
use App\Notifications\InvoiceOverdue;
use App\Notifications\PaymentReceived;
use App\Services\Billing\ContainerPlans;
use App\Services\Payments\Gateways\StripeGateway;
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
    public function __construct(private readonly GatewayRegistry $registry, private readonly ContainerPlans $plans) {}

    /** Start a prepaid taka subscription: a pending subscription, its first invoice, and a redirect to pay it. */
    public function checkoutTaka(Container $container, Plan $plan, string $interval, string $gateway, Payer $payer): string
    {
        $this->assertUsable($gateway, 'BDT');
        $amount = $plan->bdtPrice($interval);
        if (! $amount) {
            throw ValidationException::withMessages(['plan' => "{$plan->name} has no taka price for this interval."]);
        }

        $attempt = DB::transaction(function () use ($container, $plan, $interval, $gateway, $amount) {
            $this->voidPending($container);
            $sub = GatewaySubscription::create([
                'container_id' => $container->id, 'workspace_id' => $container->workspace_id, 'plan_id' => $plan->id,
                'interval' => $interval, 'gateway' => $gateway, 'currency' => 'BDT', 'amount_minor' => $amount, 'status' => 'pending',
            ]);
            $invoice = $this->invoiceFor($sub, $plan, $interval, $amount, now(), now());

            return $this->newAttempt($invoice, $gateway);
        });

        return $this->registry->redirect($gateway)->start($attempt, $payer, $this->returnUrl($attempt));
    }

    /** Start a Stripe subscription through Checkout; the webhook activates it. */
    public function checkoutStripe(Container $container, Plan $plan, string $interval, string $email): string
    {
        $this->assertUsable('stripe', 'USD');
        $amount = $plan->activePrice($interval)?->amount_cents;
        if (! $amount) {
            throw ValidationException::withMessages(['plan' => "{$plan->name} has no price for this interval."]);
        }
        $sub = DB::transaction(function () use ($container, $plan, $interval, $amount) {
            $this->voidPending($container);

            return GatewaySubscription::create([
                'container_id' => $container->id, 'workspace_id' => $container->workspace_id, 'plan_id' => $plan->id,
                'interval' => $interval, 'gateway' => 'stripe', 'currency' => 'USD', 'amount_minor' => $amount, 'status' => 'pending',
            ]);
        });
        $back = rtrim(config('platform.frontend_url'), '/')."/app/containers/{$container->id}";

        return app(StripeGateway::class)->checkout($sub, $email, "{$back}?payment=paid", "{$back}?payment=canceled");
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
        return DB::transaction(function () use ($attempt, $params) {
            $attempt = GatewayPaymentAttempt::lockForUpdate()->findOrFail($attempt->id);
            if ($attempt->status === 'paid') {
                return $attempt;
            }
            $result = $this->registry->redirect($attempt->gateway)->verify($attempt, $params);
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

    /** Apply a paid invoice to its subscription and container. */
    public function applyPaidInvoice(GatewayInvoice $invoice): void
    {
        $sub = $invoice->subscription;
        $container = $invoice->container;
        if (! $sub || in_array($sub->status, ['ended', 'canceled'], true) || ! $container || $container->trashed()) {
            $invoice->forceFill(['status' => 'paid_late'])->save();
            $this->orphaned($invoice, 'paid after its subscription ended');

            return;
        }

        $sub->forceFill([
            'status' => 'active',
            'plan_id' => $invoice->plan_id,
            'interval' => $invoice->interval,
            'amount_minor' => $invoice->amount_minor,
            'current_period_start' => $sub->status === 'pending' ? $invoice->period_start : ($sub->current_period_start ?? $invoice->period_start),
            'current_period_end' => $invoice->period_end,
            'grace_ends_at' => null,
        ])->save();
        $this->syncPlan($sub, replaceComp: true);
    }

    /**
     * Put the container on the plan of the paid invoice covering now, once that period has started.
     * A payment replaces a comp; the hourly renewal run leaves a comp alone.
     */
    public function syncPlan(GatewaySubscription $sub, bool $replaceComp = false): void
    {
        $current = $sub->invoices()->whereIn('status', ['paid'])->where('period_start', '<=', now())
            ->latest('period_start')->first();
        $container = $sub->container;
        if (! $current || ! $container || $container->trashed() || ($container->comped_plan_id && ! $replaceComp)) {
            return;
        }
        if ($current->period_start->lte(now()) && $sub->current_period_start?->lt($current->period_start)) {
            $sub->forceFill(['current_period_start' => $current->period_start])->save();
        }
        $this->plans->assign($container, $current->plan, [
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

    /** The period ended unpaid: keep the plan through the grace days, then end. */
    public function markPastDue(GatewaySubscription $sub): void
    {
        $sub->update(['status' => 'past_due', 'grace_ends_at' => $sub->current_period_end->copy()->addDays((int) config('payments.grace_days', 7))]);
        $container = $sub->container;
        if ($container && ! $container->trashed()) {
            $container->forceFill(['billing_state' => 'past_due'])->save();
        }
        $invoice = $sub->invoices()->where('status', 'open')->latest('id')->first();
        if ($invoice) {
            $invoice->loadMissing('workspace');
            Notification::send($this->billingContacts($invoice), new InvoiceOverdue($invoice, $sub->grace_ends_at));
        }
        PlatformEvents::fire('subscription.past_due', $this->summary($sub, 'taka renewal unpaid'));
    }

    /** Stop billing: void open invoices and return the container to the default plan (unless comped). */
    public function end(GatewaySubscription $sub, string $status, string $why): void
    {
        $wasLive = $sub->isLive();
        DB::transaction(function () use ($sub, $status, $wasLive) {
            $sub->update(['status' => $status, 'ended_at' => now(), 'grace_ends_at' => null]);
            $sub->invoices()->where('status', 'open')->update(['status' => 'void']);
            $container = $sub->container;
            // Only a subscription that was paying for the container decides its plan; an unpaid checkout never did.
            if ($wasLive && $container && ! $container->trashed() && ! $container->comped_plan_id) {
                $this->plans->assign($container, Plan::default(), ['billing_state' => null]);
            }
        });
        if ($wasLive) {
            PlatformEvents::fire('subscription.canceled', $this->summary($sub, $why));
        }
    }

    private function summary(GatewaySubscription $sub, string $what): array
    {
        $sub->loadMissing('workspace', 'container');
        $name = $sub->container?->name ?? 'deleted container';

        return [
            'workspace' => $sub->workspace->name, 'container' => $name, 'gateway' => $sub->gateway,
            'summary' => "{$sub->workspace->name} / {$name}: {$what} ({$sub->gateway})",
        ];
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

        $invoice->loadMissing('workspace', 'container');
        Notification::send($this->billingContacts($invoice), new PaymentReceived($invoice));
        PlatformEvents::fire('transaction.completed', [
            'workspace' => $invoice->workspace->name, 'invoice' => $invoice->number, 'gateway' => $attempt->gateway,
            'summary' => "{$invoice->workspace->name}: ".Money::format($invoice->amount_minor, $invoice->currency)." via {$attempt->gateway}",
        ]);
    }

    private function orphaned(GatewayInvoice $invoice, string $what, ?GatewayPaymentAttempt $attempt = null): void
    {
        if (in_array($invoice->status, ['open', 'void'], true)) {
            $invoice->forceFill([
                'status' => 'paid_late', 'paid_at' => $invoice->paid_at ?? now(),
                'paid_gateway' => $invoice->paid_gateway ?? $attempt?->gateway, 'reference' => $invoice->reference ?? $attempt?->reference,
            ])->save();
        }
        $invoice->loadMissing('workspace');
        PlatformEvents::fire('payment.orphaned', [
            'workspace' => $invoice->workspace->name, 'invoice' => $invoice->number,
            'summary' => "{$invoice->workspace->name} / {$invoice->number}: {$what}. Refund it from the gateway's portal.",
        ]);
    }

    /** Owners and billing members of the invoice's workspace. */
    public function billingContacts(GatewayInvoice $invoice)
    {
        return $invoice->workspace->members()->wherePivotIn('role', ['owner', 'billing'])->get();
    }

    private function assertUsable(string $gateway, string $currency): void
    {
        if (! $this->registry->enabled($gateway) || $this->registry->get($gateway)->currency() !== $currency) {
            throw ValidationException::withMessages(['gateway' => 'This payment method is not available.']);
        }
    }

    private function voidPending(Container $container): void
    {
        $pending = $container->gatewaySubscriptions()->where('status', 'pending')->get();
        foreach ($pending as $sub) {
            $sub->update(['status' => 'canceled', 'ended_at' => now()]);
            $sub->invoices()->where('status', 'open')->update(['status' => 'void']);
        }
    }

    private function invoiceFor(GatewaySubscription $sub, Plan $plan, string $interval, int $amount, \DateTimeInterface $start, \DateTimeInterface $due): GatewayInvoice
    {
        $start = Carbon::instance($start);

        return GatewayInvoice::create([
            'gateway_subscription_id' => $sub->id, 'workspace_id' => $sub->workspace_id, 'container_id' => $sub->container_id,
            'plan_id' => $plan->id, 'interval' => $interval, 'currency' => $sub->currency, 'amount_minor' => $amount, 'status' => 'open',
            'period_start' => $start, 'period_end' => $interval === 'year' ? $start->copy()->addYear() : $start->copy()->addMonth(),
            'due_at' => $due,
        ]);
    }

    private function newAttempt(GatewayInvoice $invoice, string $gateway): GatewayPaymentAttempt
    {
        return GatewayPaymentAttempt::create([
            'gateway_invoice_id' => $invoice->id, 'gateway' => $gateway, 'tran_id' => GatewayPaymentAttempt::newTranId(),
        ]);
    }
}
