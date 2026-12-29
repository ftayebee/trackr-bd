<?php

namespace App\Console\Commands;

use App\Services\FollowUps\FollowUpRunner;
use App\Support\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('followups:run {--dry-run : List what would be sent; send and log nothing}')]
#[Description('Send the follow-up emails and SMS that are due')]
class RunFollowUps extends Command
{
    public function handle(FollowUpRunner $runner): int
    {
        $dryRun = (bool) $this->option('dry-run');
        if (! $dryRun && ! Settings::get('followups.enabled')) {
            $this->info('Follow-ups are switched off (Admin → Settings → Follow-ups).');

            return self::SUCCESS;
        }

        $rows = $runner->run(dryRun: $dryRun);
        if (! $rows) {
            $this->info('Nothing is due.');

            return self::SUCCESS;
        }
        $this->table(['Email', 'Message', 'About', 'Channel', 'Outcome'], $rows);
        if (Settings::get('followups.test_mode')) {
            $this->info('Test mode is on: messages go to the test address and number only.');
        }

        return self::SUCCESS;
    }
}
