<?php

namespace App\Console\Commands;

use App\Enums\DomainStatus;
use App\Jobs\RecheckDomainJob;
use App\Models\Domain;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('domains:recheck-active')]
#[Description('Queue a DNS recheck of every active custom domain, so a removed record is noticed')]
class RecheckActiveDomains extends Command
{
    public function handle(): int
    {
        $queued = 0;
        Domain::where('kind', 'custom')->where('status', DomainStatus::Active)
            ->lazyById(500)
            ->each(function (Domain $domain) use (&$queued) {
                RecheckDomainJob::dispatch($domain);
                $queued++;
            });

        $this->info("Queued {$queued} rechecks.");

        return self::SUCCESS;
    }
}
