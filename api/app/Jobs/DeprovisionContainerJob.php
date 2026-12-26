<?php

namespace App\Jobs;

use App\Models\Container;
use App\Services\Gateway\GatewayRoutes;
use App\Services\Runtime\ContainerProvisioner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Removes a container's runtime and routes. Plain values: the row may already be gone. */
class DeprovisionContainerJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [10, 30, 60, 120];

    /** @param  list<string>  $hosts  hosts to drop from the gateway (empty when only stopping the runtime) */
    public function __construct(public string $publicId, public array $hosts = [])
    {
        $this->onQueue('provision');
    }

    public function handle(ContainerProvisioner $provisioner, GatewayRoutes $routes): void
    {
        $status = Container::query()->where('public_id', $this->publicId)->value('status');
        if ($status !== null && ! $status->isStopped()) {
            return; // resumed since: what runs now belongs to the new deploy
        }

        $provisioner->deprovision($this->publicId);
        foreach ($this->hosts as $host) {
            $routes->forgetHost($host);
        }
    }
}
