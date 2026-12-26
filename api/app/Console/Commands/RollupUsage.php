<?php

namespace App\Console\Commands;

use App\Services\Usage\EventRollup;
use App\Services\Usage\UsageRollup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('usage:rollup')]
#[Description('Copy gateway request and event counters into the hourly tables and re-evaluate limits')]
class RollupUsage extends Command
{
    public function handle(UsageRollup $rollup, EventRollup $events): int
    {
        $rollup->run(now());
        $events->run(now());

        return self::SUCCESS;
    }
}
