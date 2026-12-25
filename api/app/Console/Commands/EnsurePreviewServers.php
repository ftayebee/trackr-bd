<?php

namespace App\Console\Commands;

use App\Enums\ContainerStatus;
use App\Jobs\WarmPreviewCertificateJob;
use App\Models\Container;
use App\Services\Runtime\ContainerProvisioner;
use App\Services\Runtime\Docker\DockerCli;
use App\Services\Runtime\Docker\DockerUnavailable;
use App\Services\Runtime\DockerProvisioner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('containers:ensure-preview')]
#[Description('Start a GTM preview server for every running container whose preview is missing, failed or stopped, and get missing preview certificates (safe to re-run)')]
class EnsurePreviewServers extends Command
{
    public function handle(ContainerProvisioner $provisioner, DockerCli $docker): int
    {
        if (! $provisioner instanceof DockerProvisioner) {
            $this->info('This provisioner runs no preview servers; nothing to do.');

            return self::SUCCESS;
        }

        try {
            $actual = $docker->list();
        } catch (DockerUnavailable $e) {
            $this->warn('Docker is not reachable: '.$e->getMessage());

            return self::SUCCESS;
        }

        $done = 0;
        Container::query()->where('status', ContainerStatus::Running->value)->with(['region', 'plan'])
            ->each(function (Container $container) use ($provisioner, $actual, &$done) {
                $live = $actual[DockerProvisioner::previewName($container->public_id)]['running'] ?? false;
                if (! empty($container->runtime['preview_port']) && $live) {
                    if (WarmPreviewCertificateJob::dispatchIfNeeded($container)) {
                        $this->line("{$container->public_id}: preview certificate requested");
                    }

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
