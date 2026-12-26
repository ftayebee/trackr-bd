<?php

namespace App\Observers;

use App\Enums\ContainerStatus;
use App\Jobs\DeprovisionContainerJob;
use App\Jobs\ProvisionContainerJob;
use App\Models\Container;
use App\Services\ContainerMover;
use App\Services\Gateway\GatewayRoutes;
use App\Support\PlatformEvents;
use Illuminate\Support\Facades\DB;

/**
 * Reacts to changes made outside the provisioner (dashboard, admin tooling):
 * pausing or disabling frees the runtime, resuming redeploys it, and plan, limit
 * or gateway setting changes reach the gateway. The provisioner's own provisioning /
 * running / error transitions are ignored here. Jobs and routes wait for the
 * surrounding transaction to commit.
 */
class ContainerObserver
{
    public function __construct(private readonly GatewayRoutes $routes) {}

    public function updated(Container $container): void
    {
        if ($container->wasChanged('status')) {
            $before = ContainerStatus::tryFrom((string) ($container->getPrevious()['status'] ?? ''));
            $now = $container->status;

            if ($now === ContainerStatus::Error) {
                self::reportError($container);
            }

            if ($now->isStopped()) {
                DeprovisionContainerJob::dispatch($container->public_id)->afterCommit();
                $container->forceFill(['runtime' => null])->saveQuietly();
                $this->publish($container);

                return;
            }
            if ($before?->isStopped()) {
                app(ContainerMover::class)->closeFailed($container);
                $this->publish($container);
                if ($container->gtm_config) {
                    ProvisionContainerJob::dispatch($container)->afterCommit();
                }

                return;
            }
        }

        if ($container->wasChanged(['plan_id', 'limit_state', 'geo_headers'])) {
            $this->publish($container);
        }
    }

    /** Tell the admins' channels. Also for a guarded UPDATE, which fires no model event. */
    public static function reportError(Container $container): void
    {
        PlatformEvents::fire('container.error', [
            'container' => $container->public_id, 'name' => $container->name,
            'workspace_id' => $container->workspace_id, 'reason' => $container->status_reason,
        ]);
    }

    private function publish(Container $container): void
    {
        DB::afterCommit(fn () => $this->routes->publishContainer($container));
    }
}
