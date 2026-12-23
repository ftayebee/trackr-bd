<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContainerStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminContainerResource;
use App\Jobs\DeprovisionContainerJob;
use App\Models\Container;
use App\Models\Plan;
use App\Services\Billing\SubscriptionManager;
use App\Services\DomainLimits;
use App\Services\Gateway\GatewayRoutes;
use App\Services\Usage\LimitEvaluator;
use App\Support\AdminAudit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContainerAdminController extends Controller
{
    /** Extra comp guards (billing adds "no active subscription"); each returns an error message or null. */
    public static array $compGuards = [];

    public function index(Request $request)
    {
        $containers = Container::query()
            ->with(['workspace', 'region', 'plan', 'compedPlan'])
            ->withCount('domains')
            ->when($request->string('q')->trim()->value(), fn ($query, string $q) => $query->where(
                fn ($w) => $w->where('public_id', $q)->orWhere('name', 'like', "%{$q}%")->orWhere('gtm_container_id', $q)
            ))
            ->when($request->string('status')->value(), fn ($q, $status) => $q->where('status', $status))
            ->when($request->string('region')->value(), fn ($q, $code) => $q->whereHas('region', fn ($r) => $r->where('code', $code)))
            ->when($request->string('plan')->value(), fn ($q, $code) => $q->whereHas('plan', fn ($p) => $p->where('code', $code)))
            ->when($request->string('limit')->value() === 'over', fn ($q) => $q->whereIn('limit_state', ['warn_100', 'grace', 'blocked']))
            ->latest()
            ->paginate(25);

        return AdminContainerResource::collection($containers);
    }

    public function show(Container $container)
    {
        return $this->resource($container);
    }

    public function pause(Container $container)
    {
        $this->transition($container, [ContainerStatus::Running, ContainerStatus::Error, ContainerStatus::Provisioning]);
        $container->forceFill(['status' => ContainerStatus::Paused])->save();
        AdminAudit::record('container.paused', $container, $container->workspace);

        return $this->resource($container);
    }

    public function resume(Container $container)
    {
        $this->transition($container, [ContainerStatus::Paused, ContainerStatus::Disabled]);
        if ($container->workspace->suspended_at) {
            return response()->json([
                'error' => 'workspace_suspended',
                'message' => 'This customer is suspended. Unsuspend the customer to bring its containers back.',
            ], 409);
        }
        $container->forceFill([
            'status' => $container->gtm_config ? ContainerStatus::Provisioning : ContainerStatus::AwaitingConfig,
            'status_reason' => null,
        ])->save();
        AdminAudit::record('container.resumed', $container, $container->workspace);

        return $this->resource($container);
    }

    public function disable(Request $request, Container $container)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $container->forceFill([
            'status' => ContainerStatus::Disabled,
            'status_reason' => $data['reason'],
            'status_before_suspend' => null,
        ])->save();
        AdminAudit::record('container.disabled', $container, $container->workspace, ['reason' => $data['reason']]);

        return $this->resource($container);
    }

    public function destroy(Container $container)
    {
        // Same as a customer delete: billing stops now, without a refund; nothing is deleted if Paddle fails.
        try {
            app(SubscriptionManager::class)->stopBillingForDeletion($container);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => 'paddle_error', 'message' => 'Could not cancel this container\'s Paddle subscription, so it was not deleted. Try again in a minute.'], 502);
        }
        AdminAudit::record('container.deleted', $container, $container->workspace, ['name' => $container->name]);
        $hosts = $container->routeHosts();
        $container->domains()->delete();
        $container->delete();
        DeprovisionContainerJob::dispatch($container->public_id, $hosts);

        return response()->noContent();
    }

    public function comp(Request $request, Container $container)
    {
        $data = $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'code')],
            'until' => ['nullable', 'date', 'after:today'],
        ]);
        foreach (self::$compGuards as $guard) {
            if ($message = $guard($container)) {
                throw ValidationException::withMessages(['plan' => $message]);
            }
        }

        $plan = Plan::where('code', $data['plan'])->firstOrFail();
        $container->forceFill([
            'plan_id' => $plan->id,
            'comped_plan_id' => $plan->id,
            'comped_until' => isset($data['until']) ? now()->parse($data['until'])->endOfDay() : null,
        ])->save();
        app(LimitEvaluator::class)->evaluate($container->fresh());
        app(DomainLimits::class)->check($container->fresh());
        AdminAudit::record('container.comped', $container, $container->workspace, [
            'plan' => $plan->code, 'until' => $data['until'] ?? null,
        ]);

        return $this->resource($container);
    }

    public function removeComp(Container $container)
    {
        if ($container->comped_plan_id) {
            $container->forceFill([
                'plan_id' => Plan::default()->id,
                'comped_plan_id' => null,
                'comped_until' => null,
            ])->save();
            app(LimitEvaluator::class)->evaluate($container->fresh());
            app(DomainLimits::class)->check($container->fresh());
            AdminAudit::record('container.comp_removed', $container, $container->workspace);
        }

        return $this->resource($container);
    }

    /**
     * Custom limits for this container over its plan's: monthly requests and custom domains. Null (or empty) puts a
     * limit back to the plan's. They stay through plan changes until an admin clears them.
     */
    public function limits(Request $request, Container $container)
    {
        $data = $request->validate([
            'request_limit' => ['present', 'nullable', 'integer', 'min:1', 'max:1000000000'],
            'domain_limit' => ['present', 'nullable', 'integer', 'min:0', 'max:1000'],
        ]);
        $before = ['requests' => $container->request_limit_override, 'domains' => $container->domain_limit_override];
        $container->forceFill([
            'request_limit_override' => $data['request_limit'],
            'domain_limit_override' => $data['domain_limit'],
        ])->save();

        if ($container->wasChanged(['request_limit_override', 'domain_limit_override'])) {
            app(LimitEvaluator::class)->evaluate($container->fresh());
            app(DomainLimits::class)->check($container->fresh());
            app(GatewayRoutes::class)->publishContainer($container->fresh());
            AdminAudit::record('container.limits_changed', $container, $container->workspace, [
                'before' => $before, 'after' => ['requests' => $data['request_limit'], 'domains' => $data['domain_limit']],
            ]);
        }

        return $this->resource($container);
    }

    /** @param  ContainerStatus[]  $from */
    private function transition(Container $container, array $from): void
    {
        if (! in_array($container->status, $from, true)) {
            abort(response()->json([
                'error' => 'invalid_transition',
                'message' => "This can't be done while the container is {$container->status->value}.",
            ], 409));
        }
    }

    private function resource(Container $container): AdminContainerResource
    {
        return new AdminContainerResource($container->refresh()->load(['workspace', 'region', 'plan', 'compedPlan', 'domains']));
    }
}
