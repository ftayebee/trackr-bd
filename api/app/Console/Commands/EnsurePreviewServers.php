<?php

namespace App\Console\Commands;

use App\Enums\ContainerStatus;
use App\Models\Container;
use App\Services\Runtime\ContainerProvisioner;
use App\Services\Runtime\DockerProvisioner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('containers:ensure-preview')]
#[Description('Start a GTM preview server for every running container that has none (safe to re-run)')]
class EnsurePreviewServers extends Command
{
    public function handle(ContainerProvisioner $provisioner): int
    {
        if (! $provisioner instanceof DockerProvisioner) {
            $this->info('This provisioner runs no preview servers; nothing to do.');

            return self::SUCCESS;
        }

        $done = 0;
        Container::query()->where('status', ContainerStatus::Running->value)->with(['region', 'plan'])
            ->each(function (Container $container) use ($provisioner, &$done) {
                if (! empty($container->runtime['preview_port'])) {
                    return;
                }
                $provisioner->ensurePreview($container);
                $runtime = $container->fresh()->runtime ?? [];
                $this->line(isset($runtime['preview_port'])
                    ? "{$container->public_id}: preview server running on port {$runtime['preview_port']}"
                    : "{$container->public_id}: preview server failed: ".($runtime['preview_error'] ?? 'unknown'));
                $done++;
            });

        $this->info("Checked {$done} container(s).");

        return self::SUCCESS;
    }
}
