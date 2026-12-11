<?php

namespace App\Observers;

use App\Enums\ContainerStatus;
use App\Jobs\DeprovisionContainerJob;
use App\Jobs\ProvisionContainerJob;
use App\Models\Container;
use App\Services\Gateway\GatewayRoutes;

/**
 * Reacts to changes made outside the provisioner (dashboard, Filament admin):
 * pausing or disabling frees the runtime, resuming redeploys it, and plan or
 * limit changes reach the gateway. The provisioner's own provisioning / running /
 * error transitions are ignored here.
 */
class ContainerObserver
{
    private const STOPPED = [ContainerStatus::Paused, ContainerStatus::Disabled];

    public function __construct(private readonly GatewayRoutes $routes) {}

    public function updated(Container $container): void
    {
        if ($container->wasChanged('status')) {
            $before = ContainerStatus::tryFrom((string) ($container->getPrevious()['status'] ?? ''));
            $now = $container->status;

            if (in_array($now, self::STOPPED, true)) {
                DeprovisionContainerJob::dispatch($container->public_id);
                $container->forceFill(['runtime' => null])->saveQuietly();
                $this->routes->publishContainer($container);

                return;
            }
            if (in_array($before, self::STOPPED, true) && $container->gtm_config) {
                ProvisionContainerJob::dispatch($container);

                return;
            }
        }

        if ($container->wasChanged(['plan_id', 'limit_state'])) {
            $this->routes->publishContainer($container);
        }
    }
}
