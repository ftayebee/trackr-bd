<?php

namespace App\Services\Payments;

use App\Models\Container;
use App\Models\GatewayInvoice;
use App\Models\GatewayPaymentAttempt;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Notifications\PaymentReceived;
use App\Services\Billing\ContainerPlans;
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
        $this->syncPlan($sub);
    }

    /** Put the container on the plan of the paid invoice covering now, once that period has started. */
    public function syncPlan(GatewaySubscription $sub): void
    {
        $current = $sub->invoices()->whereIn('status', ['paid'])->where('period_start', '<=', now())
            ->latest('period_start')->first();
        $container = $sub->container;
        if (! $current || ! $container || $container->trashed()) {
            return;
        }
        if ($current->period_start->lte(now()) && $sub->current_period_start?->lt($current->period_start)) {
            $sub->forceFill(['current_period_start' => $current->period_start])->save();
        }
        $this->plans->assign($container, $current->plan, [
            'billing_state' => null, 'comped_plan_id' => null, 'comped_until' => null,
        ]);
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
