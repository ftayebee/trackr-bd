<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanResource;
use App\Models\AuditLog;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Services\Billing\Coupons;
use App\Services\Billing\SubscriptionManager;
use App\Services\Billing\WorkspacePlans;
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
 * The account's plan and subscription: one plan covers every container in the workspace. Anyone in the
 * workspace can see it; Owner and Billing members change it. These routes stay open while a workspace is suspended, so it can pay.
 */
class BillingController extends Controller
{
    public function __construct(
        private readonly SubscriptionManager $subscriptions,
        private readonly LocalBilling $local,
        private readonly GatewayRegistry $gateways,
        private readonly Coupons $coupons,
    ) {}

    public function show(Request $request, Workspace $workspace)
    {
        $this->authorize('view', $workspace);

        return response()->json($this->state($request, $workspace));
    }

    public function checkout(Request $request, Workspace $workspace)
    {
        $this->authorize('manageBilling', $workspace);
        $data = $request->validate([
            'gateway' => ['nullable', 'string', Rule::in(array_keys(GatewayRegistry::DRIVERS))],
            'coupon' => ['nullable', 'string', 'max:40'],
        ]);
        $gateway = $data['gateway'] ?? 'paddle';
        if ($workspace->isPaying()) {
            return response()->json(['error' => 'already_subscribed', 'message' => 'Your account already has a subscription. Change its plan instead.'], 409);
        }
        if (! $this->offered($gateway)) {
            throw ValidationException::withMessages(['gateway' => 'This payment method is not available.']);
        }
        // A coupon discounts this first payment only; renewals bill the plan's price.
        $coupon = filled($data['coupon'] ?? null) ? $this->coupons->resolve($data['coupon'], $workspace) : null;
        if ($gateway === 'paddle') {
            [$plan, $interval] = $this->validated($request, requireInterval: true, intervals: BillingPeriods::USD, workspace: $workspace);

            return $this->paddle(function () use ($workspace, $plan, $interval, $coupon) {
                $params = $this->subscriptions->checkout($workspace->load('owner'), $plan, $interval, $coupon);
                if ($coupon) {
                    AuditLog::record('subscription.checkout_started', $workspace, $workspace, ['plan' => $plan->code, 'interval' => $interval, 'gateway' => 'paddle', 'coupon' => $coupon->code]);
                }

                return response()->json($params);
            });
        }

        $plan = Plan::where('code', $request->validate(['plan' => ['required', 'string', Rule::exists('plans', 'code')]])['plan'])->firstOrFail();
        $this->ensureChoosable($plan, $workspace);
        $intervals = $this->gateways->get($gateway)->currency() === 'BDT' ? BillingPeriods::enabled() : BillingPeriods::USD;
        $interval = $request->validate(['interval' => ['required', Rule::in($intervals)]])['interval'];
        $workspace->load('owner');

        return $this->gateway(function () use ($request, $workspace, $plan, $interval, $gateway, $coupon) {
            $url = $gateway === 'stripe'
                ? $this->local->checkoutStripe($workspace, $plan, $interval, $workspace->billingEmail(), $coupon)
                : $this->local->checkoutTaka($workspace, $plan, $interval, $gateway, $this->payer($request, $workspace), $coupon);
            AuditLog::record('subscription.checkout_started', $workspace, $workspace, array_filter(['plan' => $plan->code, 'interval' => $interval, 'gateway' => $gateway, 'coupon' => $coupon?->code]));

            return response()->json(['redirect_url' => $url]);
        });
    }

    /**
     * Check a coupon code before checkout. The plan picker works out each plan's first payment from the answer;
     * checkout works it out again and has the last word.
     */
    public function coupon(Request $request, Workspace $workspace)
    {
        $this->authorize('manageBilling', $workspace);
        $code = $request->validate(['code' => ['required', 'string', 'max:40']])['code'];
        if ($workspace->isPaying()) {
            throw ValidationException::withMessages(['coupon' => 'Coupon codes are for a first payment. Your account already has a subscription.']);
        }
        $coupon = $this->coupons->resolve($code, $workspace);

        return response()->json(['code' => $coupon->code, 'type' => $coupon->type, 'value' => $coupon->value, 'currency' => $coupon->currency]);
    }

    public function changePlan(Request $request, Workspace $workspace)
    {
        $this->authorize('manageBilling', $workspace);
        $local = $workspace->gatewaySubscription();
        [$plan, $interval] = $this->validated($request, requireInterval: false,
            intervals: $local?->currency === 'BDT' ? BillingPeriods::enabled() : BillingPeriods::USD, workspace: $workspace);
        if ($local) {
            return $this->gateway(function () use ($request, $workspace, $local, $plan, $interval) {
                $this->changeLocal($local, $workspace, $plan, $interval);
                AuditLog::record('subscription.changed', $workspace, $workspace, ['plan' => $plan->code, 'interval' => $interval, 'gateway' => $local->gateway]);

                return response()->json($this->state($request, $workspace->refresh()));
            });
        }
        $sub = $this->live($workspace);

        return $this->paddle(function () use ($request, $workspace, $sub, $plan, $interval) {
            $result = $this->subscriptions->change($sub, $workspace, $plan, $interval);
            AuditLog::record('subscription.'.$result, $workspace, $workspace, ['plan' => $plan->code, 'interval' => $interval]);

            return response()->json($this->state($request, $workspace->refresh()));
        });
    }

    public function cancel(Request $request, Workspace $workspace)
    {
        $this->authorize('manageBilling', $workspace);
        if ($local = $workspace->gatewaySubscription()) {
            return $this->setLocalCancel($request, $workspace, $local, true);
        }
        $sub = $this->live($workspace);

        return $this->paddle(function () use ($request, $workspace, $sub) {
            $this->subscriptions->cancel($sub, $workspace, now: false);
            AuditLog::record('subscription.cancel_scheduled', $workspace, $workspace);

            return response()->json($this->state($request, $workspace->refresh()));
        });
    }

    public function resume(Request $request, Workspace $workspace)
    {
        $this->authorize('manageBilling', $workspace);
        if ($local = $workspace->gatewaySubscription()) {
            if (! $local->cancel_at_period_end) {
                throw ValidationException::withMessages(['subscription' => 'There is no scheduled cancellation to undo.']);
            }

            return $this->setLocalCancel($request, $workspace, $local, false);
        }
        $sub = $this->live($workspace);

        return $this->paddle(function () use ($request, $workspace, $sub) {
            $this->subscriptions->undoCancel($sub);
            AuditLog::record('subscription.cancel_undone', $workspace, $workspace);

            return response()->json($this->state($request, $workspace->refresh()));
        });
    }

    public function paymentMethodUrl(Workspace $workspace)
    {
        $this->authorize('manageBilling', $workspace);
        if ($local = $workspace->gatewaySubscription()) {
            abort_unless($local->gateway === 'stripe' && $local->external_customer_id, 409, 'Taka payments are made per invoice; there is no saved payment method.');
            $back = rtrim(config('platform.frontend_url'), '/').'/app/billing';

            return $this->gateway(fn () => response()->json(['url' => app(StripeGateway::class)->portalUrl($local->external_customer_id, $back)]));
        }
        $sub = $this->live($workspace);

        return $this->paddle(fn () => response()->json(['url' => $sub->paymentMethodUpdateUrl()]));
    }

    private function state(Request $request, Workspace $workspace): array
    {
        $workspace->loadMissing(['plan', 'compedPlan']);
        $sub = $workspace->liveSubscription()?->load('items');
        $local = $sub ? null : $workspace->gatewaySubscription();
        $containers = $workspace->containers()->orderBy('created_at')->get(['id', 'name', 'period_requests']);
        $price = $sub?->planPrice();
        $scheduled = $sub?->scheduledPrice();
        $cancelAt = $sub?->ends_at?->isFuture() ? $sub->ends_at : null;

        return [
            'plan' => ['code' => $workspace->plan->code, 'name' => $workspace->plan->name],
            'limits' => [
                'requests' => $workspace->requestLimit(),
                'containers' => $workspace->containerLimit(),
                'domains_per_container' => $workspace->plan->domain_limit,
                'custom_requests' => $workspace->request_limit_override !== null,
                'custom_containers' => $workspace->container_limit_override !== null,
            ],
            // The shared monthly request pool and each container's part of it.
            'usage' => [
                'requests' => (int) $workspace->period_requests,
                'state' => $workspace->limit_state,
                'window_started_at' => $workspace->period_started_at,
                'window_ends_at' => $workspace->period_ends_at,
                'containers' => $containers->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'requests' => (int) $c->period_requests])->all(),
            ],
            'containers_count' => $containers->count(),
            'interval' => $price?->interval,
            'status' => $sub?->status,
            'next_billed_at' => $cancelAt ? null : $sub?->next_billed_at,
            'next_amount_cents' => $cancelAt || ! $sub ? null : ($scheduled ?? $price)?->amount_cents,
            'scheduled' => $scheduled ? ['plan' => ['code' => $scheduled->plan->code, 'name' => $scheduled->plan->name], 'interval' => $scheduled->interval, 'at' => $sub->scheduled_for] : null,
            'cancel_at' => $cancelAt,
            'past_due' => $workspace->billing_state === 'past_due',
            'paused_by_suspension' => (bool) $sub?->paused_by_suspension,
            'comped_until' => $workspace->comped_plan_id ? $workspace->comped_until : null,
            'comped' => $workspace->comped_plan_id !== null,
            'can_manage' => $request->user()->can('manageBilling', $workspace),
            'gateway' => $sub ? 'paddle' : $local?->gateway,
            'gateways' => array_map(fn (string $key) => [
                'key' => $key, 'label' => $this->gateways->get($key)->label(),
                'currency' => $this->gateways->get($key)->currency(), 'renews' => $this->gateways->get($key)->renews(),
            ], array_values(array_filter([...$this->gateways->enabledFor('USD'), ...$this->gateways->enabledFor('BDT')], $this->offered(...)))),
            'local' => $local ? $this->localState($local) : null,
            'billing_phone' => $workspace->billing_phone,
            // On sale to everyone, plus custom plans an admin offered to this customer.
            'available' => Plan::with('activePrices')->availableTo($workspace)->orderBy('sort')->get()
                ->map(fn (Plan $p) => [
                    'code' => $p->code, 'name' => $p->name, 'custom' => ! $p->public, 'request_limit' => $p->request_limit, 'domain_limit' => $p->domain_limit, 'container_limit' => $p->container_limit,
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

    private function changeLocal(GatewaySubscription $local, Workspace $workspace, Plan $plan, ?string $interval): void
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
        app(WorkspacePlans::class)->assign($workspace, $plan, ['comped_plan_id' => null, 'comped_until' => null]);
    }

    private function setLocalCancel(Request $request, Workspace $workspace, GatewaySubscription $local, bool $cancel)
    {
        return $this->gateway(function () use ($request, $workspace, $local, $cancel) {
            if ($local->gateway === 'stripe') {
                app(StripeGateway::class)->setCancelAtPeriodEnd($local->external_id, $cancel);
                $local->update(['cancel_at_period_end' => $cancel]);
            } else {
                $this->local->cancelAtPeriodEnd($local, $cancel);
            }
            AuditLog::record($cancel ? 'subscription.cancel_scheduled' : 'subscription.cancel_undone', $workspace, $workspace, ['gateway' => $local->gateway]);

            return response()->json($this->state($request, $workspace->refresh()));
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
    private function validated(Request $request, bool $requireInterval, array $intervals, Workspace $workspace): array
    {
        $data = $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'code')],
            'interval' => [$requireInterval ? 'required' : 'required_unless:plan,free', 'nullable', Rule::in($intervals)],
        ]);
        $plan = Plan::where('code', $data['plan'])->firstOrFail();
        $this->ensureChoosable($plan, $workspace);

        return [$plan, $data['interval'] ?? null];
    }

    /**
     * A plan this customer may choose: on sale, or a custom plan offered to them. Their current plan stays choosable
     * (to change its billing period) even after it is hidden or retired.
     */
    private function ensureChoosable(Plan $plan, Workspace $workspace): void
    {
        if ($plan->id === $workspace->plan_id || $plan->isAvailableTo($workspace)) {
            return;
        }
        throw ValidationException::withMessages(['plan' => 'This plan is not available.']);
    }

    private function live(Workspace $workspace): Subscription
    {
        $sub = $workspace->liveSubscription();
        abort_unless($sub, 409, 'Your account has no subscription.');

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
