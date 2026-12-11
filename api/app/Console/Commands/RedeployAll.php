<?php

namespace App\Console\Commands;

use App\Enums\ContainerStatus;
use App\Jobs\ProvisionContainerJob;
use App\Models\Container;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('containers:redeploy-all')]
#[Description('Queue a fresh deploy for every container that has a GTM config (e.g. after switching provisioner)')]
class RedeployAll extends Command
{
    public function handle(): int
    {
        $count = 0;
        Container::query()
            ->whereNotNull('gtm_config')
            ->whereNotIn('status', [ContainerStatus::Paused, ContainerStatus::Disabled])
            ->each(function (Container $container) use (&$count) {
                ProvisionContainerJob::dispatch($container);
                $count++;
            });
        $this->info("Queued {$count} deploy(s) on the provision queue.");

        return self::SUCCESS;
    }
}
