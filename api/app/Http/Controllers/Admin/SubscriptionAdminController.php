<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BillingAccount;
use App\Models\Container;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Services\Billing\SubscriptionManager;
use App\Services\Billing\SubscriptionMapper;
use App\Services\Billing\SubscriptionPresenter;
use App\Support\AdminAudit;
use App\Support\BillingPeriods;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Paddle\Exceptions\PaddleException;

class SubscriptionAdminController extends Controller
{
    public function __construct(private readonly SubscriptionManager $subscriptions) {}

    public function index(Request $request)
    {
        $page = Subscription::query()
            ->where('type', 'like', 'container:%')
            ->when($request->string('status')->value(), fn ($q, $s) => $q->where('status', $s))
            ->when($request->string('plan')->value(), function ($q, string $code) {
                $prices = PlanPrice::whereHas('plan', fn ($p) => $p->where('code', $code))->whereNotNull('paddle_price_id')->pluck('paddle_price_id');
                $q->whereHas('items', fn ($i) => $i->whereIn('price_id', $prices));
            })
            ->when($request->string('q')->trim()->value(), function ($q, string $term) {
                $containers = Container::withTrashed()->where('name', 'like', "%{$term}%")
                    ->orWhere('public_id', $term)
                    ->orWhereHas('workspace', fn ($w) => $w->where('name', 'like', "%{$term}%"))
                    ->pluck('id')->map(fn ($id) => "container:{$id}");
                $q->where(fn ($w) => $w->whereIn('type', $containers)->orWhere('paddle_id', $term)
                    ->orWhereHasMorph('billable', [BillingAccount::class], fn ($b) => $b->where('email', 'like', "%{$term}%")));
            })
            ->latest('id')
            ->paginate(25)->withQueryString();

        return response()->json([
            'data' => SubscriptionPresenter::rows($page->getCollection()),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function changePlan(Request $request, Subscription $subscription)
    {
        $data = $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'code')],
            'interval' => ['required_unless:plan,free', 'nullable', Rule::in(BillingPeriods::ALL)],
            'proration' => ['required', Rule::in(['now', 'next_period'])],
        ]);
        $container = $this->container($subscription);
        $plan = Plan::where('code', $data['plan'])->firstOrFail();
        $before = $subscription->planPrice()?->plan?->code;

        return $this->act($subscription, function () use ($subscription, $container, $plan, $data, $before) {
            $result = $this->subscriptions->change($subscription, $container, $plan, $data['interval'] ?? null, $data['proration']);
            AdminAudit::record('subscription.plan_changed', $container, $container->workspace, [
                'subscription' => $subscription->paddle_id, 'from' => $before, 'to' => $plan->code,
                'interval' => $data['interval'] ?? null, 'proration' => $data['proration'], 'result' => $result,
            ]);
        });
    }

    public function cancel(Request $request, Subscription $subscription)
    {
        $data = $request->validate(['when' => ['required', Rule::in(['now', 'period_end'])]]);
        $container = $this->container($subscription);

        return $this->act($subscription, function () use ($subscription, $container, $data) {
            $this->subscriptions->cancel($subscription, $container, $data['when'] === 'now');
            AdminAudit::record('subscription.canceled', $container, $container->workspace, ['subscription' => $subscription->paddle_id, 'when' => $data['when']]);
        });
    }

    public function pause(Subscription $subscription)
    {
        $container = $this->container($subscription);
        abort_unless(in_array($subscription->status, ['active', 'trialing', 'past_due'], true), 409, 'Only an active subscription can be paused.');

        return $this->act($subscription, function () use ($subscription, $container) {
            $subscription->pauseNow();
            app(SubscriptionMapper::class)->map($container, $subscription->refresh());
            AdminAudit::record('subscription.paused', $container, $container->workspace, ['subscription' => $subscription->paddle_id]);
        });
    }

    public function resume(Subscription $subscription)
    {
        $container = $this->container($subscription);
        abort_unless($subscription->paused() || $subscription->onPausedGracePeriod(), 409, 'This subscription is not paused.');

        return $this->act($subscription, function () use ($subscription, $container) {
            $subscription->resume();
            $subscription->forceFill(['paused_by_suspension' => false])->save();
            app(SubscriptionMapper::class)->map($container, $subscription->refresh());
            AdminAudit::record('subscription.resumed', $container, $container->workspace, ['subscription' => $subscription->paddle_id]);
        });
    }

    private function container(Subscription $subscription): Container
    {
        $container = Container::with('workspace')->find($subscription->containerId());
        if (! $container) {
            throw ValidationException::withMessages(['subscription' => 'This subscription\'s container no longer exists. Manage it in Paddle.']);
        }

        return $container;
    }

    private function act(Subscription $subscription, \Closure $call)
    {
        try {
            $call();
        } catch (PaddleException|\App\Services\Billing\PaddleException $e) {
            report($e);

            return response()->json(['error' => 'paddle_error', 'message' => 'Paddle refused: '.$e->getMessage()], 502);
        }

        $fresh = $subscription->fresh(['items', 'billable']);

        return response()->json(['data' => SubscriptionPresenter::rows(new Collection([$fresh]))[0]]);
    }
}
