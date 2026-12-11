<?php

namespace App\Console\Commands;

use App\Services\Gateway\GatewayRoutes;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('gateway:sync')]
#[Description('Rebuild the gateway route map in Redis from the database')]
class GatewaySync extends Command
{
    public function handle(GatewayRoutes $routes): int
    {
        $count = $routes->syncAll();
        $this->info("Published {$count} host(s) to the gateway bus (".config('platform.gateway.bus').').');

        return self::SUCCESS;
    }
}
