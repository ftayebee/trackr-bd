<?php

namespace App\Console\Commands;

use App\Enums\DomainStatus;
use App\Jobs\WarmUpCertificateJob;
use App\Models\Domain;
use App\Services\Gateway\GatewayCerts;
use App\Services\Gateway\RouteBus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Local tool: after the test CA (Pebble) restarts with a new root, drop every stored
 * certificate and the ACME account, tell gateways to clear their caches, and fetch new
 * certificates. Active domains stay active throughout.
 */
#[Signature('certificates:reset')]
#[Description('Clear all gateway certificates and re-issue them (after a test CA restart)')]
class ResetCertificates extends Command
{
    public function handle(GatewayCerts $certs, RouteBus $bus): int
    {
        $certs->purgeAll();
        $bus->publishControl('tls-reset');

        $count = 0;
        Domain::query()->where('kind', 'custom')
            ->whereIn('status', [DomainStatus::Active, DomainStatus::Issuing])
            ->each(function (Domain $domain) use (&$count) {
                WarmUpCertificateJob::dispatch($domain->id, rewarm: $domain->status === DomainStatus::Active);
                $count++;
            });

        $this->info("Certificates cleared; {$count} custom domain(s) queued for new certificates. Built-in hosts get theirs on the next HTTPS request.");

        return self::SUCCESS;
    }
}
