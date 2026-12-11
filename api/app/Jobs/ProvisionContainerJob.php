<?php

namespace App\Jobs;

use App\Enums\ContainerStatus;
use App\Models\Container;
use App\Services\Runtime\ContainerProvisioner;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProvisionContainerJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public Container $container)
    {
        $this->onQueue('provision');
    }

    public function uniqueId(): string
    {
        return $this->container->id;
    }

    public function handle(ContainerProvisioner $provisioner): void
    {
        $provisioner->provision($this->container);
    }

    public function failed(Throwable $e): void
    {
        $this->container->forceFill([
            'status' => ContainerStatus::Error,
            'status_reason' => 'Provisioning failed: '.$e->getMessage(),
        ])->save();
    }
}
