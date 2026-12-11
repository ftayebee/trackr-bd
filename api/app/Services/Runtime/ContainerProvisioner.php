<?php

namespace App\Services\Runtime;

use App\Models\Container;

interface ContainerProvisioner
{
    /** Deploy (or redeploy) the sGTM runtime for this container's current config. */
    public function provision(Container $container): void;

    /** Stop and remove the runtime. */
    public function deprovision(Container $container): void;

    /** True when no real data plane exists (shown in the UI). */
    public function isSimulated(): bool;
}
