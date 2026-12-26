<?php

namespace App\Jobs;

use App\Enums\ContainerStatus;
use App\Models\Container;
use App\Observers\ContainerObserver;
use App\Services\Gateway\GatewayRoutes;
use App\Services\Runtime\ContainerProvisioner;
use App\Services\Runtime\DockerProvisioner;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Deploys a container's current config. Holds the id, not the model, so a
 * container deleted before or during the run is still cleaned up.
 */
class ProvisionContainerJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** Retries are for infrastructure errors only; a config that fails readiness ends in `error` at once. */
    public int $tries = 3;

    /** docker run (up to 240 s with an image pull) + ready_timeout (120 s) + margin. The database queue's retry_after is 480 s. */
    public int $timeout = 420;

    public string $containerId;

    public function __construct(Container $container)
    {
        $this->containerId = $container->id;
        $this->onQueue('provision');
    }

    public function uniqueId(): string
    {
        return $this->containerId;
    }

    public function handle(ContainerProvisioner $provisioner): void
    {
        $container = Container::withTrashed()->find($this->containerId);
        if (! $container) {
            return;
        }
        if ($container->trashed()) {
            $this->tearDown($container, $provisioner);

            return;
        }

        $deployedConfigHash = hash('sha256', (string) $container->gtm_config);
        $provisioner->provision($container);

        $fresh = Container::withTrashed()->find($this->containerId);
        if (! $fresh || $fresh->trashed()) {
            $this->tearDown($fresh ?? $container, $provisioner);
        } elseif (hash('sha256', (string) $fresh->gtm_config) !== $deployedConfigHash) {
            self::dispatch($fresh); // the config changed while we were deploying the old one
        }
    }

    public function failed(Throwable $e): void
    {
        $container = Container::find($this->containerId);
        if (! $container || ($container->status === ContainerStatus::Error && $container->status_reason)) {
            return;
        }
        // Guarded like the provisioner's own writes: a container paused or disabled meanwhile stays so.
        $failed = Container::query()->whereKey($container->id)
            ->whereNotIn('status', [ContainerStatus::Paused, ContainerStatus::Disabled])
            ->update([
                'status' => ContainerStatus::Error,
                'status_reason' => 'Provisioning failed: '.str(DockerProvisioner::scrub($e->getMessage(), (string) $container->gtm_config))->limit(200),
            ]);
        if ($failed) {
            ContainerObserver::reportError($container->refresh());
            app(GatewayRoutes::class)->publishContainer($container);
        }
    }

    private function tearDown(Container $container, ContainerProvisioner $provisioner): void
    {
        $provisioner->deprovision($container->public_id);
        $routes = app(GatewayRoutes::class);
        foreach ($container->domains()->pluck('host') as $host) {
            $routes->forgetHost($host);
        }
    }
}
