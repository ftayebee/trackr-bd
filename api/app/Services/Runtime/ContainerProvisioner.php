<?php

namespace App\Services\Runtime;

use App\Models\Container;

interface ContainerProvisioner
{
    /** Deploy (or redeploy) the sGTM runtime for this container's current config. */
    public function provision(Container $container): void;

    /** Stop and remove the runtime. Takes the public id so it works after the row is gone. */
    public function deprovision(string $publicId): void;

    /** True when no real data plane exists (shown in the UI). */
    public function isSimulated(): bool;
}
