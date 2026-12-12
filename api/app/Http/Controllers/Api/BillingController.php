<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanResource;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\SubscriptionManager;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Laravel\Paddle\Exceptions\PaddleException;

/**
 * A container's plan and subscription. Anyone in the workspace can see it; Owner and Billing
 * members change it. These routes stay open while a workspace is suspended, so it can pay.
 */
class BillingController extends Controller
{
    public function __construct(private readonly SubscriptionManager $subscriptions) {}

    public function show(Request $request, Container $container)
    {
        $this->authorize('view', $container);

        return response()->json($this->state($request, $container));
    }

    public function checkout(Request $request, Container $container)
    {
        $this->authorize('manageBilling', $container);
        [$plan, $interval] = $this->validated($request, requireInterval: true);
        if ($container->liveSubscription()) {
            return response()->json(['error' => 'already_subscribed', 'message' => 'This container already has a subscription. Change its plan instead.'], 409);
        }

        return $this->paddle(fn () => response()->json($this->subscriptions->checkout($container->load('workspace.owner'), $plan, $interval)));
    }

    public function changePlan(Request $request, Container $container)
    {
        $this->authorize('manageBilling', $container);
        [$plan, $interval] = $this->validated($request, requireInterval: false);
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
        $sub = $this->live($container);

        return $this->paddle(fn () => response()->json(['url' => $sub->paymentMethodUpdateUrl()]));
    }

    private function state(Request $request, Container $container): array
    {
        $container->loadMissing(['plan', 'workspace']);
        $sub = $container->liveSubscription()?->load('items');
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
            'available' => Plan::with('activePrices')->where('public', true)->whereNull('retired_at')->orderBy('sort')->get()
                ->map(fn (Plan $p) => ['code' => $p->code, 'name' => $p->name, 'request_limit' => $p->request_limit, 'domain_limit' => $p->domain_limit, 'features' => $p->features ?? [], 'prices' => PlanResource::prices($p)])
                ->all(),
        ];
    }

    /** @return array{0: Plan, 1: ?string} */
    private function validated(Request $request, bool $requireInterval): array
    {
        $data = $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'code')],
            'interval' => [$requireInterval ? 'required' : 'required_unless:plan,free', 'nullable', Rule::in(['month', 'year'])],
        ]);

        return [Plan::where('code', $data['plan'])->firstOrFail(), $data['interval'] ?? null];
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
