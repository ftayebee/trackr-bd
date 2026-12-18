<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanResource;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Services\Billing\ContainerPlans;
use App\Services\Billing\SubscriptionManager;
use App\Services\Payments\GatewayException;
use App\Services\Payments\GatewayRegistry;
use App\Services\Payments\Gateways\StripeGateway;
use App\Services\Payments\LocalBilling;
use App\Services\Payments\Payer;
use App\Support\BdtPrice;
use App\Support\BillingPeriods;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Paddle\Exceptions\PaddleException;

/**
 * A container's plan and subscription. Anyone in the workspace can see it; Owner and Billing
 * members change it. These routes stay open while a workspace is suspended, so it can pay.
 */
class BillingController extends Controller
{
    public function __construct(
        private readonly SubscriptionManager $subscriptions,
        private readonly LocalBilling $local,
        private readonly GatewayRegistry $gateways,
    ) {}

    public function show(Request $request, Container $container)
    {
        $this->authorize('view', $container);

        return response()->json($this->state($request, $container));
    }

    public function checkout(Request $request, Container $container)
    {
        $this->authorize('manageBilling', $container);
        $data = $request->validate(['gateway' => ['nullable', 'string', Rule::in(array_keys(GatewayRegistry::DRIVERS))]]);
        $gateway = $data['gateway'] ?? 'paddle';
        if ($container->liveSubscription() || $container->gatewaySubscription()) {
            return response()->json(['error' => 'already_subscribed', 'message' => 'This container already has a subscription. Change its plan instead.'], 409);
        }
        if (! $this->offered($gateway)) {
            throw ValidationException::withMessages(['gateway' => 'This payment method is not available.']);
        }
        if ($gateway === 'paddle') {
            [$plan, $interval] = $this->validated($request, requireInterval: true, intervals: BillingPeriods::USD, container: $container);

            return $this->paddle(fn () => response()->json($this->subscriptions->checkout($container->load('workspace.owner'), $plan, $interval)));
        }

        $plan = Plan::where('code', $request->validate(['plan' => ['required', 'string', Rule::exists('plans', 'code')]])['plan'])->firstOrFail();
        $this->ensureChoosable($plan, $container);
        $intervals = $this->gateways->get($gateway)->currency() === 'BDT' ? BillingPeriods::enabled() : BillingPeriods::USD;
        $interval = $request->validate(['interval' => ['required', Rule::in($intervals)]])['interval'];
        $container->load('workspace.owner');

        return $this->gateway(function () use ($request, $container, $plan, $interval, $gateway) {
            $url = $gateway === 'stripe'
                ? $this->local->checkoutStripe($container, $plan, $interval, $container->workspace->billingEmail())
                : $this->local->checkoutTaka($container, $plan, $interval, $gateway, $this->payer($request, $container->workspace));
            AuditLog::record('subscription.checkout_started', $container, $container->workspace, ['plan' => $plan->code, 'interval' => $interval, 'gateway' => $gateway]);

            return response()->json(['redirect_url' => $url]);
        });
    }

    public function changePlan(Request $request, Container $container)
    {
        $this->authorize('manageBilling', $container);
        $local = $container->gatewaySubscription();
        [$plan, $interval] = $this->validated($request, requireInterval: false,
            intervals: $local?->currency === 'BDT' ? BillingPeriods::enabled() : BillingPeriods::USD, container: $container);
        if ($local) {
            return $this->gateway(function () use ($request, $container, $local, $plan, $interval) {
                $this->changeLocal($local, $container, $plan, $interval);
                AuditLog::record('subscription.changed', $container, $container->workspace, ['plan' => $plan->code, 'interval' => $interval, 'gateway' => $local->gateway]);

                return response()->json($this->state($request, $container->refresh()));
            });
        }
        $sub = $this->live($container);

        return $this->paddle(function () use ($request, $container, $sub, $plan, $interval) {
            $result = $this->subscriptions->change($sub, $container, $plan, $interval);
            AuditLog::record('subscription.'.$result, $container, $container->workspace, ['plan' => $plan->code, 'interval' => $interval]);

            return response()->json($this->state($request, $container->refresh()));
        });
    }

    public function cancel(Request $request, Container $container)
    {
        $this->authorize('manageBilling', $container);
        if ($local = $container->gatewaySubscription()) {
            return $this->setLocalCancel($request, $container, $local, true);
        }
        $sub = $this->live($container);

        return $this->paddle(function () use ($request, $container, $sub) {
            $this->subscriptions->cancel($sub, $container, now: false);
            AuditLog::record('subscription.cancel_scheduled', $container, $container->workspace);

            return response()->json($this->state($request, $container->refresh()));
        });
    }

    public function resume(Request $request, Container $container)
    {
        $this->authorize('manageBilling', $container);
        if ($local = $container->gatewaySubscription()) {
            if (! $local->cancel_at_period_end) {
                throw ValidationException::withMessages(['subscription' => 'There is no scheduled cancellation to undo.']);
            }

            return $this->setLocalCancel($request, $container, $local, false);
        }
        $sub = $this->live($container);

        return $this->paddle(function () use ($request, $container, $sub) {
            $this->subscriptions->undoCancel($sub);
            AuditLog::record('subscription.cancel_undone', $container, $container->workspace);

            return response()->json($this->state($request, $container->refresh()));
        });
    }

    public function paymentMethodUrl(Container $container)
    {
        $this->authorize('manageBilling', $container);
        if ($local = $container->gatewaySubscription()) {
            abort_unless($local->gateway === 'stripe' && $local->external_customer_id, 409, 'Taka payments are made per invoice; there is no saved payment method.');
            $back = rtrim(config('platform.frontend_url'), '/')."/app/containers/{$container->id}";

            return $this->gateway(fn () => response()->json(['url' => app(StripeGateway::class)->portalUrl($local->external_customer_id, $back)]));
        }
        $sub = $this->live($container);

        return $this->paddle(fn () => response()->json(['url' => $sub->paymentMethodUpdateUrl()]));
    }

    private function state(Request $request, Container $container): array
    {
        $container->loadMissing(['plan', 'workspace']);
        $sub = $container->liveSubscription()?->load('items');
        $local = $sub ? null : $container->gatewaySubscription();
        $price = $sub?->planPrice();
        $scheduled = $sub?->scheduledPrice();
        $cancelAt = $sub?->ends_at?->isFuture() ? $sub->ends_at : null;

        return [
            'plan' => ['code' => $container->plan->code, 'name' => $container->plan->name],
            'interval' => $price?->interval,
            'status' => $sub?->status,
            'next_billed_at' => $cancelAt ? null : $sub?->next_billed_at,
            'next_amount_cents' => $cancelAt || ! $sub ? null : ($scheduled ?? $price)?->amount_cents,
            'scheduled' => $scheduled ? ['plan' => ['code' => $scheduled->plan->code, 'name' => $scheduled->plan->name], 'interval' => $scheduled->interval, 'at' => $sub->scheduled_for] : null,
            'cancel_at' => $cancelAt,
            'past_due' => $container->billing_state === 'past_due',
            'paused_by_suspension' => (bool) $sub?->paused_by_suspension,
            'comped_until' => $container->comped_plan_id ? $container->comped_until : null,
            'comped' => $container->comped_plan_id !== null,
            'can_manage' => $request->user()->can('manageBilling', $container),
            'gateway' => $sub ? 'paddle' : $local?->gateway,
            'gateways' => array_map(fn (string $key) => [
                'key' => $key, 'label' => $this->gateways->get($key)->label(),
                'currency' => $this->gateways->get($key)->currency(), 'renews' => $this->gateways->get($key)->renews(),
            ], array_values(array_filter([...$this->gateways->enabledFor('USD'), ...$this->gateways->enabledFor('BDT')], $this->offered(...)))),
            'local' => $local ? $this->localState($local) : null,
            'billing_phone' => $container->workspace->billing_phone,
            // On sale to everyone, plus custom plans an admin offered to this customer.
            'available' => Plan::with('activePrices')->availableTo($container->workspace)->orderBy('sort')->get()
                ->map(fn (Plan $p) => [
                    'code' => $p->code, 'name' => $p->name, 'custom' => ! $p->public, 'request_limit' => $p->request_limit, 'domain_limit' => $p->domain_limit,
                    'features' => $p->features ?? [], 'prices' => PlanResource::prices($p),
                    'bdt' => collect(BillingPeriods::enabled())->mapWithKeys(fn ($i) => [$i => $p->bdtPrice($i)])->all(), // poisha: what taka checkout charges
                    'bdt_estimate' => BdtPrice::all($p), // whole taka shown beside USD: the admin's taka price, else USD at the display rate
                ])
                ->all(),
        ];
    }

    private function localState(GatewaySubscription $local): array
    {
        $local->loadMissing(['plan', 'scheduledPlan']);
        $open = $local->invoices()->where('status', 'open')->latest('id')->first();

        return [
            'status' => $local->status,
            'gateway' => $local->gateway,
            'currency' => $local->currency,
            'amount_minor' => $local->amount_minor,
            'plan' => ['code' => $local->plan->code, 'name' => $local->plan->name],
            'interval' => $local->interval,
            'renews' => $this->gateways->get($local->gateway)->renews(),
            'period_end' => $local->current_period_end,
            'cancel_at_period_end' => $local->cancel_at_period_end,
            'grace_ends_at' => $local->grace_ends_at,
            'scheduled' => $local->scheduledPlan ? ['plan' => ['code' => $local->scheduledPlan->code, 'name' => $local->scheduledPlan->name], 'interval' => $local->scheduled_interval] : null,
            'open_invoice' => $open ? ['id' => $open->id, 'number' => $open->number, 'amount_minor' => $open->amount_minor, 'currency' => $open->currency, 'due_at' => $open->due_at] : null,
        ];
    }

    private function changeLocal(GatewaySubscription $local, Container $container, Plan $plan, ?string $interval): void
    {
        if ($local->gateway !== 'stripe') {
            $this->local->scheduleChange($local, $plan, $interval);

            return;
        }
        $stripe = app(StripeGateway::class);
        if ($plan->isFree()) {
            $stripe->setCancelAtPeriodEnd($local->external_id, true);
            $local->update(['cancel_at_period_end' => true]);

            return;
        }
        $interval ??= $local->interval;
        $amount = $plan->activePrice($interval)?->amount_cents;
        if (! $amount || $plan->retired_at) {
            throw ValidationException::withMessages(['plan' => "{$plan->name} is not available for this interval."]);
        }
        $stripe->changePrice($local, $plan, $interval, $amount);
        $local->update(['plan_id' => $plan->id, 'interval' => $interval, 'amount_minor' => $amount, 'cancel_at_period_end' => false]);
        app(ContainerPlans::class)->assign($container, $plan, ['comped_plan_id' => null, 'comped_until' => null]);
    }

    private function setLocalCancel(Request $request, Container $container, GatewaySubscription $local, bool $cancel)
    {
        return $this->gateway(function () use ($request, $container, $local, $cancel) {
            if ($local->gateway === 'stripe') {
                app(StripeGateway::class)->setCancelAtPeriodEnd($local->external_id, $cancel);
                $local->update(['cancel_at_period_end' => $cancel]);
            } else {
                $this->local->cancelAtPeriodEnd($local, $cancel);
            }
            AuditLog::record($cancel ? 'subscription.cancel_scheduled' : 'subscription.cancel_undone', $container, $container->workspace, ['gateway' => $local->gateway]);

            return response()->json($this->state($request, $container->refresh()));
        });
    }

    /** The paying customer as the taka gateways want them; asks for a phone number once and keeps it on the workspace. */
    private function payer(Request $request, Workspace $workspace): Payer
    {
        $data = $request->validate([
            'phone' => [$workspace->billing_phone ? 'nullable' : 'required', 'string', 'regex:/^\+?[0-9]{10,15}$/'],
        ], ['phone.required' => 'Add a mobile number: taka gateways need one.', 'phone.regex' => 'Use digits only, like 01712345678.']);
        if (! empty($data['phone']) && $data['phone'] !== $workspace->billing_phone) {
            $workspace->forceFill(['billing_phone' => $data['phone']])->save();
        }

        return new Payer($request->user()->name, $workspace->billingEmail(), $workspace->billing_phone, $workspace->billing_country ?: 'BD');
    }

    /** Gateway failures become a 502 the dashboard can show. */
    private function gateway(\Closure $call)
    {
        try {
            return $call();
        } catch (GatewayException $e) {
            report($e);

            return response()->json(['error' => 'gateway_error', 'message' => $e->getMessage()], 502);
        }
    }

    /** A gateway new customers can pay with: switched on and set up, and not USD while USD is switched off. */
    private function offered(string $gateway): bool
    {
        return $this->gateways->enabled($gateway)
            && ($this->gateways->get($gateway)->currency() === 'BDT' || BillingPeriods::usdEnabled());
    }

    /**
     * @param  list<string>  $intervals  the billing periods allowed here
     * @return array{0: Plan, 1: ?string}
     */
    private function validated(Request $request, bool $requireInterval, array $intervals, Container $container): array
    {
        $data = $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'code')],
            'interval' => [$requireInterval ? 'required' : 'required_unless:plan,free', 'nullable', Rule::in($intervals)],
        ]);
        $plan = Plan::where('code', $data['plan'])->firstOrFail();
        $this->ensureChoosable($plan, $container);

        return [$plan, $data['interval'] ?? null];
    }

    /**
     * A plan this customer may choose: on sale, or a custom plan offered to them. Their current plan stays choosable
     * (to change its billing period) even after it is hidden or retired.
     */
    private function ensureChoosable(Plan $plan, Container $container): void
    {
        if ($plan->id === $container->plan_id || $plan->isAvailableTo($container->workspace)) {
            return;
        }
        throw ValidationException::withMessages(['plan' => 'This plan is not available.']);
    }

    private function live(Container $container): Subscription
    {
        $sub = $container->liveSubscription();
        abort_unless($sub, 409, 'This container has no subscription.');

        return $sub->load('items');
    }

    /** Paddle failures become a 502 the dashboard can show, instead of a 500. */
    private function paddle(\Closure $call)
    {
        try {
            return $call();
        } catch (PaddleException|\App\Services\Billing\PaddleException $e) {
            report($e);

            return response()->json(['error' => 'paddle_error', 'message' => 'Paddle could not complete this. Try again in a minute.'], 502);
        }
    }
}
