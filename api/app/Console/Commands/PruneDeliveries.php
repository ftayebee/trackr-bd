<?php

namespace App\Console\Commands;

use App\Models\NotificationDelivery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('notifications:prune')]
#[Description('Delete platform-event delivery records older than 30 days')]
class PruneDeliveries extends Command
{
    public function handle(): int
    {
        $deleted = NotificationDelivery::where('created_at', '<', now()->subDays(30))->delete();
        $this->info("Deleted {$deleted} delivery record(s).");

        return self::SUCCESS;
    }
}
