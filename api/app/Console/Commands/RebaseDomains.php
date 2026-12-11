<?php

namespace App\Console\Commands;

use App\Services\DomainRebaser;
use App\Services\Gateway\GatewayRoutes;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('platform:rebase-domains')]
#[Description('Rewrite region ingress hosts and built-in container hosts to TRACKING_BASE_DOMAIN, then resync the gateway')]
class RebaseDomains extends Command
{
    public function handle(DomainRebaser $rebaser, GatewayRoutes $routes): int
    {
        $changed = $rebaser->rebase();
        $hosts = $routes->syncAll();
        $this->info('Base domain: '.config('platform.tracking_base_domain')."; {$changed} built-in host(s) rewritten; {$hosts} host(s) published.");

        return self::SUCCESS;
    }
}
