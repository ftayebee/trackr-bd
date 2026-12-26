<?php

namespace App\Services\Runtime;

use App\Enums\ContainerStatus;
use App\Models\Container;
use App\Models\Region;
use Illuminate\Support\Facades\Log;

/**
 * Stand-in until the Nomad + gtm-cloud-image runtime exists (roadmap phase 2).
 * Marks the container running without starting anything.
 */
final class SimulatedProvisioner implements ContainerProvisioner
{
    public function provision(Container $container): void
    {
        Log::info('Simulated provision', ['container' => $container->public_id, 'gtm' => $container->gtm_container_id]);

        // Guarded like the Docker provisioner: a container paused or disabled meanwhile stays so.
        Container::query()->whereKey($container->id)
            ->where('status', ContainerStatus::Provisioning)
            ->update(['status' => ContainerStatus::Running, 'status_reason' => null, 'provisioned_at' => now()]);
        $container->refresh();
    }

    public function deprovision(string $publicId): void
    {
        Log::info('Simulated deprovision', ['container' => $publicId]);
    }

    public function checkDestination(Container $container, Region $destination): ?string
    {
        return null;
    }

    public function isSimulated(): bool
    {
        return true;
    }
}
