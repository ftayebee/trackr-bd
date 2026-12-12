<?php

namespace App\Console\Commands;

use App\Enums\DomainStatus;
use App\Models\Container;
use App\Services\DomainLimits;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('domains:enforce-limits')]
#[Description('Send domain-limit reminders and disconnect extra custom domains once their grace ends')]
class EnforceDomainLimits extends Command
{
    public function handle(DomainLimits $limits): int
    {
        $now = now();
        Container::query()
            ->where(fn ($q) => $q->whereNotNull('domains_grace_until')
                ->orWhereHas('domains', fn ($d) => $d->where('status', DomainStatus::OverLimit)))
            ->with(['plan', 'workspace'])
            ->each(function (Container $c) use ($limits, $now) {
                $limits->remindIfDue($c, $now);
                $limits->check($c, $now);
            });

        return self::SUCCESS;
    }
}
