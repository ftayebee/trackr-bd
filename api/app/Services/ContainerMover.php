<?php

namespace App\Services;

use App\Enums\ContainerMoveStatus;
use App\Enums\ContainerStatus;
use App\Enums\DomainStatus;
use App\Jobs\MoveContainerRegionJob;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\ContainerMove;
use App\Models\Domain;
use App\Models\Region;
use App\Models\User;
use App\Services\Gateway\GatewayRoutes;
use App\Services\Runtime\ContainerProvisioner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Moves a paused container to another region:
 *   queued -> checking -> switching -> awaiting_dns -> completed   (failed from the first three)
 * The check runs beside the container and changes nothing. The switch is one transaction, after which the
 * container is at its new addresses and still paused. awaiting_dns lasts until every custom domain that
 * needs a new DNS record is active again (or removed).
 */
class ContainerMover
{
    public function __construct(
        private readonly ContainerProvisioner $provisioner,
        private readonly GatewayRoutes $routes,
    ) {}

    /**
     * The regions this container may move to: every other active one and, while a move waits for DNS, the region
     * it came from even if that is retired, for a customer who cannot change the DNS. A plan rule goes here too.
     *
     * @return Collection<int, Region>
     */
    public static function destinations(Container $container): Collection
    {
        // Not openMove: that is the way back itself once it is queued.
        $wayBack = ContainerMove::where('container_id', $container->id)->whereNull('closed_at')
            ->where('status', ContainerMoveStatus::AwaitingDns)->select('from_region_id');

        return Region::whereKeyNot($container->region_id)
            ->where(fn ($query) => $query->where('active', true)->orWhereIn('id', $wayBack))
            ->orderBy('sort')->orderBy('id')->get();
    }

    /** Record a move and queue it. The caller holds the container's row lock and has checked that it may start. */
    public function start(Container $container, Region $destination, User $by): ContainerMove
    {
        $this->closeFailed($container);
        $move = ContainerMove::create([
            'container_id' => $container->id,
            'from_region_id' => $container->region_id,
            'to_region_id' => $destination->id,
            'status' => ContainerMoveStatus::Queued,
            'requested_by' => $by->id,
        ]);
        $this->audit('container.region_change_started', $move, $container);
        MoveContainerRegionJob::dispatch($move)->afterCommit();

        return $move;
    }

    public function run(ContainerMove $move): void
    {
        if (! $this->advance($move, ContainerMoveStatus::Queued, ContainerMoveStatus::Checking)) {
            return;
        }

        $container = Container::with(['region', 'plan', 'workspace'])->find($move->container_id);
        $destination = $move->to;
        $problem = $this->obstacle($container, $destination)
            ?? ($container->gtm_config ? $this->provisioner->checkDestination($container, $destination) : null);
        if ($problem !== null) {
            $this->fail($move, $problem);

            return;
        }

        if ($this->advance($move, ContainerMoveStatus::Checking, ContainerMoveStatus::Switching)) {
            $problem = $this->switch($move, $destination);
            if ($problem !== null) {
                $this->fail($move, $problem);
            }
        }
    }

    /** Mark a move that has not switched yet as failed. Does nothing to a move that ended, or that is past its switch. */
    public function fail(ContainerMove $move, string $reason): void
    {
        $container = Container::withTrashed()->with('workspace')->find($move->container_id);
        $reason = Str::limit($reason, 450);
        $failed = ContainerMove::whereKey($move->id)
            ->whereNull('closed_at')
            ->whereIn('status', ContainerMoveStatus::working())
            ->update([
                'status' => ContainerMoveStatus::Failed,
                'error' => $reason,
                // Left open for the customer to retry, unless the container is no longer there to be moved.
                'closed_at' => $container?->status->isStopped() && ! $container->trashed() ? null : now(),
            ]);
        $move->refresh();

        if ($failed && $container) {
            $this->audit('container.region_change_failed', $move, $container, ['reason' => $reason]);
        }
    }

    /** Close the container's failed moves, after marking a stuck one failed: it was retried or resumed. */
    public function closeFailed(Container $container): void
    {
        ContainerMove::where('container_id', $container->id)->whereNull('closed_at')
            ->whereIn('status', ContainerMoveStatus::working())->get()
            ->filter(fn (ContainerMove $move) => $move->isStuck())
            ->each(fn (ContainerMove $move) => $this->fail($move, ContainerMove::STUCK_REASON));

        ContainerMove::where('container_id', $container->id)->whereNull('closed_at')
            ->where('status', ContainerMoveStatus::Failed)
            ->update(['closed_at' => now()]);
    }

    /** Release the domains that are done with their DNS change, and complete a move none is waiting on any more. */
    public function settle(string $containerId): void
    {
        $waiting = ContainerMove::where('container_id', $containerId)->whereNull('closed_at')
            ->where('status', ContainerMoveStatus::AwaitingDns)->get();
        if ($waiting->isEmpty()) {
            return;
        }

        Domain::where('container_id', $containerId)->whereNotNull('container_move_id')
            ->whereIn('status', [DomainStatus::Active, DomainStatus::OverLimit])
            ->update(['container_move_id' => null]);

        ContainerMove::whereKey($waiting->modelKeys())->where('status', ContainerMoveStatus::AwaitingDns)
            ->whereNotExists(fn ($query) => $query->from('domains')->whereColumn('domains.container_move_id', 'container_moves.id'))
            ->update(['status' => ContainerMoveStatus::Completed, 'closed_at' => now()]);
    }

    /** Guarded step, so a move that was ended meanwhile never continues. A move that waited too long fails here. */
    private function advance(ContainerMove $move, ContainerMoveStatus $from, ContainerMoveStatus $to): bool
    {
        if ($move->isStuck()) {
            $this->fail($move, ContainerMove::STUCK_REASON);

            return false;
        }
        $advanced = ContainerMove::whereKey($move->id)
            ->whereNull('closed_at')
            ->where('status', $from)
            ->where('updated_at', '>', now()->subMinutes(ContainerMove::STUCK_AFTER_MINUTES))
            ->update(['status' => $to]);
        $move->refresh();

        return $advanced > 0;
    }

    /** Why the container cannot be switched to this region now, or null. */
    private function obstacle(?Container $container, Region $destination): ?string
    {
        if ($container === null) {
            return 'The container was deleted.';
        }
        if ($container->status !== ContainerStatus::Paused) {
            return 'The container is no longer paused.';
        }
        $destinations = self::destinations($container);
        if (! $destinations->contains('id', $destination->id)) {
            if ($destinations->isEmpty() && $this->hasLeft($container, $destination)) {
                return "The move to {$container->region->name} has finished, so {$destination->name} is not available any more. You can resume the container.";
            }

            return "{$destination->name} is not available any more. Choose another region.";
        }
        $taken = Domain::whereIn('host', [$container->builtinHost($destination), $container->previewHost($destination)])
            ->where('container_id', '!=', $container->id)->exists();

        return $taken ? "The container's address in {$destination->name} is already in use. Contact support." : null;
    }

    /** Whether a finished move brought the container from this region to its current one. */
    private function hasLeft(Container $container, Region $region): bool
    {
        return ContainerMove::where('container_id', $container->id)->where('status', ContainerMoveStatus::Completed)
            ->where('from_region_id', $region->id)->where('to_region_id', $container->region_id)->exists();
    }

    /** Returns the reason when nothing was switched. */
    private function switch(ContainerMove $move, Region $destination): ?string
    {
        return DB::transaction(function () use ($move, $destination): ?string {
            $container = Container::query()->with(['region', 'workspace'])->lockForUpdate()->find($move->container_id);
            $locked = ContainerMove::query()->lockForUpdate()->find($move->id);
            if ($locked?->status !== ContainerMoveStatus::Switching || $locked->closed_at !== null) {
                return null; // ended meanwhile, and recorded as such
            }
            if ($problem = $this->obstacle($container, $destination)) {
                return $problem;
            }

            $origin = $container->ingressRegion();
            $oldHosts = [$container->builtinHost(), $container->previewHost()];
            // A move gives the container the destination's addresses, also one that had kept a retired region's.
            $container->forceFill(['region_id' => $destination->id, 'address_region_id' => null])->save();
            $container->setRelation('region', $destination)->unsetRelation('addressRegion');

            $waiting = $this->rehostDomains($container, $origin, $destination, $locked);

            // A move that was still waiting for DNS is replaced by this one, which took its domains over.
            ContainerMove::where('container_id', $container->id)->whereNull('closed_at')->whereKeyNot($locked->id)
                ->update(['status' => ContainerMoveStatus::Completed, 'closed_at' => now()]);
            $locked->forceFill($waiting > 0
                ? ['status' => ContainerMoveStatus::AwaitingDns]
                : ['status' => ContainerMoveStatus::Completed, 'closed_at' => now()])->save();
            $this->audit('container.region_changed', $locked, $container);

            DB::afterCommit(function () use ($container, $oldHosts) {
                foreach ($oldHosts as $host) {
                    $this->routes->forgetHost($host);
                }
                $this->routes->publishContainer($container);
            });

            return null;
        });
    }

    /** Point the container's domains at the new region. Returns how many custom domains now wait for new DNS. */
    private function rehostDomains(Container $container, Region $origin, Region $destination, ContainerMove $move): int
    {
        $waiting = 0;
        foreach ($container->domains()->get() as $domain) {
            $domain->setRelation('container', $container);
            $domain->forceFill(['expected_target' => $destination->ingress_host]);

            if ($domain->isBuiltin()) {
                $domain->forceFill(['host' => $container->builtinHost()])->saveQuietly(); // switch() publishes

                continue;
            }

            $needsDns = $domain->needsDnsChange($origin, $destination);
            if ($needsDns) {
                $domain->forceFill(['record_type' => strtolower($domain->recordIn($destination)['type'])]);
            }
            if ($domain->status === DomainStatus::OverLimit) {
                // Not routed while over the limit; its checks start again if the plan allows it back.
                $domain->forceFill($needsDns ? [
                    'status_before_limit' => DomainStatus::PendingDns->value, 'check_attempts' => 0,
                    'checks_started_at' => now(), 'next_check_at' => now(),
                ] : [])->save();

                continue;
            }
            if ($needsDns) {
                $domain->forceFill(['container_move_id' => $move->id, 'status_reason' => null])->restartChecks();
            } elseif ($domain->container_move_id !== null) {
                $domain->forceFill(['container_move_id' => $move->id])->save();
            } else {
                $domain->save();
            }
            $waiting += $domain->container_move_id !== null ? 1 : 0;
        }

        return $waiting;
    }

    /** @param  array<string, mixed>  $extra */
    private function audit(string $action, ContainerMove $move, Container $container, array $extra = []): void
    {
        $move->loadMissing(['from', 'to']);
        AuditLog::record($action, $container, $container->workspace, [
            'name' => $container->name, 'from' => $move->from->code, 'to' => $move->to->code, ...$extra,
        ], $move->requested_by);
    }
}
