<?php

namespace App\Console\Commands;

use App\Services\Usage\UsageRollup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('usage:rollup')]
#[Description('Copy gateway request counters into usage_hourly and re-evaluate limits')]
class RollupUsage extends Command
{
    public function handle(UsageRollup $rollup): int
    {
        $rollup->run(now());

        return self::SUCCESS;
    }
}
