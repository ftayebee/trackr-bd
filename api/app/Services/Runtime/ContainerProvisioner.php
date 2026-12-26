<?php

namespace App\Services\Runtime;

use App\Models\Container;
use App\Models\Region;

interface ContainerProvisioner
{
    /** Deploy (or redeploy) the sGTM runtime for this container's current config. */
    public function provision(Container $container): void;

    /** Stop and remove the runtime. Takes the public id so it works after the row is gone. */
    public function deprovision(string $publicId): void;

    /**
     * Try the container's config with another region's settings, beside the container and without changing it.
     * Returns null when it starts, else a reason that is safe to show the customer.
     */
    public function checkDestination(Container $container, Region $destination): ?string;

    /** True when no real data plane exists (shown in the UI). */
    public function isSimulated(): bool;
}
