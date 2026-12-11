<?php

namespace App\Console\Commands;

use App\Enums\DomainStatus;
use App\Jobs\VerifyDomainJob;
use App\Models\Domain;
use App\Services\DomainVerifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('domains:check-due')]
#[Description('Queue DNS checks for custom domains that are due, and expire ones past the 72h window')]
class CheckDueDomains extends Command
{
    public function handle(DomainVerifier $verifier): int
    {
        $checking = array_map(fn (DomainStatus $s) => $s->value, array_filter(DomainStatus::cases(), fn ($s) => $s->isChecking()));

        $due = Domain::where('kind', 'custom')
            ->whereIn('status', $checking)
            ->whereNotNull('next_check_at')
            ->where('next_check_at', '<=', now())
            ->limit(500)
            ->get();

        $due->each(fn (Domain $d) => VerifyDomainJob::dispatch($d));

        $expired = Domain::with('container.workspace')
            ->where('kind', 'custom')
            ->whereIn('status', $checking)
            ->whereNull('next_check_at')
            ->get();

        $expired->each(fn (Domain $d) => $verifier->expire($d));

        $this->info("Queued {$due->count()} checks, expired {$expired->count()} domains.");

        return self::SUCCESS;
    }
}
