<?php

namespace App\Console\Commands;

use App\Enums\ContainerStatus;
use App\Models\Container;
use App\Models\ContainerMove;
use App\Services\Gateway\GatewayRoutes;
use App\Services\Runtime\ContainerProvisioner;
use App\Services\Runtime\Docker\DockerCli;
use App\Services\Runtime\Docker\DockerUnavailable;
use App\Services\Runtime\DockerProvisioner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Every minute (Docker runtime only):
 *  - running containers whose runtime is gone become `error`;
 *  - `error` containers that Docker brought back and that answer /healthz become `running`;
 *  - Docker containers with no live owner (deleted, paused, disabled) are removed;
 *  - runtimes that tried a region move's destination and were left behind are removed;
 *  - if Redis lost the route map, it is rebuilt from the database.
 *
 * Each change is a guarded UPDATE on the status that was read, so a dashboard action
 * or a provision job that moved the container meanwhile always wins.
 */
#[Signature('containers:reconcile')]
#[Description('Compare containers with Docker, repair status, remove orphans, and restore the gateway map if Redis lost it')]
class ReconcileContainers extends Command
{
    public function handle(ContainerProvisioner $provisioner, DockerCli $docker, GatewayRoutes $routes): int
    {
        if (! $provisioner instanceof DockerProvisioner) {
            $this->line('Provisioner is not docker; nothing to reconcile.');

            return self::SUCCESS;
        }

        try {
            $actual = $docker->list();
        } catch (DockerUnavailable) {
            $this->error('Docker is not reachable; no changes made.');

            return self::FAILURE;
        }

        $changes = $this->repairStatuses($actual, $docker, $provisioner, $routes);
        $changes += $this->removeOrphans($actual, $provisioner);
        $changes += $this->removeLeftoverChecks($actual, $provisioner);

        if (! $routes->busInitialized()) {
            $hosts = $routes->syncAll();
            $this->warn("Gateway map was empty; rebuilt {$hosts} host(s) from the database.");
        }
        $this->line("{$changes} change(s).");

        return self::SUCCESS;
    }

    private function repairStatuses(array $actual, DockerCli $docker, DockerProvisioner $provisioner, GatewayRoutes $routes): int
    {
        $changes = 0;
        $candidates = Container::query()
            ->whereIn('status', [ContainerStatus::Running, ContainerStatus::Error])
            ->whereNotNull('gtm_config')
            ->get(['id', 'public_id', 'status', 'runtime', 'host_port']);

        foreach ($candidates as $container) {
            $name = DockerProvisioner::containerName($container->public_id);
            $live = $actual[$name]['running'] ?? false;
            $port = $live ? $docker->publishedPort($name) : null;

            if ($container->status === ContainerStatus::Running) {
                if (! $live || ! $port) {
                    $done = $this->guarded($container, ContainerStatus::Running, [
                        'status' => ContainerStatus::Error->value,
                        'status_reason' => 'Runtime stopped unexpectedly.',
                    ]);
                    $done && $this->warn("{$container->public_id}: stopped unexpectedly");
                } elseif ($port !== ($container->runtime['port'] ?? null)) {
                    $done = $this->guarded($container, ContainerStatus::Running, [
                        'runtime' => json_encode(['port' => $port] + ($container->runtime ?? [])),
                    ]);
                    $done && $this->info("{$container->public_id}: now on port {$port}");
                } else {
                    continue;
                }
            } elseif ($live && $port && $provisioner->isHealthy($container->public_id, $port)) {
                $done = $this->guarded($container, ContainerStatus::Error, [
                    'status' => ContainerStatus::Running->value,
                    'status_reason' => null,
                    // Keep the rest of the runtime (the preview server's port or error) across the recovery.
                    'runtime' => json_encode(['port' => $port, 'image' => $container->runtime['image'] ?? config('platform.docker.image')] + ($container->runtime ?? [])),
                ]);
                $done && $this->info("{$container->public_id}: running again");
            } else {
                continue;
            }

            if ($done) {
                $routes->publishContainer($container);
                $changes++;
            }
        }

        return $changes;
    }

    /** Runtimes whose container was deleted, paused or disabled (e.g. a deprovision job that gave up). */
    private function removeOrphans(array $actual, DockerProvisioner $provisioner): int
    {
        $ids = collect($actual)->whereIn('role', ['tagging', 'preview'])->pluck('container')->filter()->unique();
        if ($ids->isEmpty()) {
            return 0;
        }
        $owners = Container::withTrashed()->whereIn('public_id', $ids)->get(['public_id', 'status', 'deleted_at'])->keyBy('public_id');

        $removed = 0;
        foreach ($ids as $id) {
            $owner = $owners[$id] ?? null;
            $orphan = ! $owner || $owner->trashed() || in_array($owner->status, [ContainerStatus::Paused, ContainerStatus::Disabled], true);
            if ($orphan) {
                $provisioner->deprovision($id);
                $this->warn("{$id}: removed orphaned runtime");
                $removed++;
            }
        }

        return $removed;
    }

    /** Check runtimes whose move is no longer in flight (e.g. a worker that was killed mid-check). */
    private function removeLeftoverChecks(array $actual, DockerProvisioner $provisioner): int
    {
        $ids = collect($actual)->where('role', 'check')->pluck('container')->filter()->unique();
        if ($ids->isEmpty()) {
            return 0;
        }
        $moving = ContainerMove::query()->with('container')->whereNull('closed_at')
            ->whereHas('container', fn ($query) => $query->whereIn('public_id', $ids))->get()
            ->filter(fn (ContainerMove $move) => $move->isInFlight())
            ->pluck('container.public_id');

        return $ids->diff($moving)->each(function (string $id) use ($provisioner) {
            $provisioner->removeCheck($id);
            $this->warn("{$id}: removed a leftover region check");
        })->count();
    }

    /** UPDATE only if the status is still the one we read. */
    private function guarded(Container $container, ContainerStatus $expected, array $values): bool
    {
        return Container::query()->whereKey($container->id)
            ->where('status', $expected->value)
            ->update($values + ['updated_at' => now()]) > 0;
    }
}
