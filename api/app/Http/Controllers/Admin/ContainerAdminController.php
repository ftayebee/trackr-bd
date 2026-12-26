<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContainerStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminContainerResource;
use App\Http\Resources\ContainerResource;
use App\Jobs\DeprovisionContainerJob;
use App\Models\Container;
use App\Models\ContainerMove;
use App\Services\ContainerMover;
use App\Services\DomainLimits;
use App\Services\Gateway\GatewayRoutes;
use App\Support\AdminAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContainerAdminController extends Controller
{
    public function index(Request $request)
    {
        $containers = Container::query()
            ->with(ContainerResource::RELATIONS)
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
        AdminAudit::record('container.paused', $container, $container->workspace, ['name' => $container->name]);

        return $this->resource($container);
    }

    /** Unlike a customer, an admin may resume while a region move still waits for DNS. */
    public function resume(Container $container, ContainerMover $mover)
    {
        DB::transaction(function () use ($container, $mover) {
            $locked = $container->lockFresh();
            $this->transition($locked, [ContainerStatus::Paused, ContainerStatus::Disabled]);
            if ($locked->workspace->suspended_at) {
                $this->conflict('workspace_suspended', 'This customer is suspended. Unsuspend the customer to bring its containers back.');
            }
            $mover->settle($locked->id);
            if ($locked->openMove?->isInFlight()) {
                $this->conflict('move_in_progress', ContainerMove::IN_PROGRESS);
            }
            // The observer closes a failed move and starts the deploy.
            $locked->forceFill([
                'status' => $locked->gtm_config ? ContainerStatus::Provisioning : ContainerStatus::AwaitingConfig,
                'status_reason' => null,
            ])->save();
            AdminAudit::record('container.resumed', $locked, $locked->workspace, ['name' => $locked->name]);
        });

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
        // The plan belongs to the account, so billing is unchanged.
        AdminAudit::record('container.deleted', $container, $container->workspace, ['name' => $container->name]);
        $hosts = $container->routeHosts();
        $container->domains()->delete();
        $container->delete();
        DeprovisionContainerJob::dispatch($container->public_id, $hosts);

        return response()->noContent();
    }

    /**
     * A custom number of custom domains for this container over its plan's. Null (or empty) puts it back to the plan's.
     * It stays through plan changes until an admin clears it. Monthly requests are the account's (Admin → Customers).
     */
    public function limits(Request $request, Container $container)
    {
        $data = $request->validate([
            'domain_limit' => ['present', 'nullable', 'integer', 'min:0', 'max:1000'],
        ]);
        $before = $container->domain_limit_override;
        $container->forceFill(['domain_limit_override' => $data['domain_limit']])->save();

        if ($container->wasChanged('domain_limit_override')) {
            app(DomainLimits::class)->check($container->fresh());
            app(GatewayRoutes::class)->publishContainer($container->fresh());
            AdminAudit::record('container.limits_changed', $container, $container->workspace, [
                'before' => ['domains' => $before], 'after' => ['domains' => $data['domain_limit']],
            ]);
        }

        return $this->resource($container);
    }

    /** @param  ContainerStatus[]  $from */
    private function transition(Container $container, array $from): void
    {
        if (! in_array($container->status, $from, true)) {
            $this->conflict('invalid_transition', "This can't be done while the container is {$container->status->value}.");
        }
    }

    private function conflict(string $error, string $message): never
    {
        abort(response()->json(['error' => $error, 'message' => $message], 409));
    }

    private function resource(Container $container): AdminContainerResource
    {
        return new AdminContainerResource($container->refresh()->load([...ContainerResource::RELATIONS, 'workspace.compedPlan', 'domains']));
    }
}
