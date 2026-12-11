<?php

namespace App\Services\Runtime;

use App\Enums\ContainerStatus;
use App\Models\Container;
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

        $container->forceFill([
            'status' => ContainerStatus::Running,
            'status_reason' => null,
            'provisioned_at' => now(),
        ])->save();
    }

    public function deprovision(Container $container): void
    {
        Log::info('Simulated deprovision', ['container' => $container->public_id]);
    }

    public function isSimulated(): bool
    {
        return true;
    }
}
