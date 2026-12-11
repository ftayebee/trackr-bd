<?php

namespace App\Jobs;

use App\Models\Domain;
use App\Services\DomainVerifier;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class VerifyDomainJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 120;

    public function __construct(public Domain $domain)
    {
        $this->onQueue('dns');
    }

    public function uniqueId(): string
    {
        return $this->domain->id;
    }

    public function handle(DomainVerifier $verifier): void
    {
        $verifier->verify($this->domain);
    }
}
