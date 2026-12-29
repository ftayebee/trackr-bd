<?php

namespace App\Jobs;

use App\Models\Domain;
use App\Services\DomainHealth;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** The hourly look at one active custom domain's DNS (domains:recheck-active). */
class RecheckDomainJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function __construct(public Domain $domain)
    {
        $this->onQueue('dns');
    }

    public function uniqueId(): string
    {
        return 'recheck:'.$this->domain->id;
    }

    public function handle(DomainHealth $health): void
    {
        $health->check($this->domain);
    }
}
