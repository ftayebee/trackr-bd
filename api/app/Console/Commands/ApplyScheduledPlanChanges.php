<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Services\Billing\SubscriptionManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('billing:apply-scheduled')]
#[Description('Swap downgrades that are due (just before the renewal they apply to)')]
class ApplyScheduledPlanChanges extends Command
{
    public function handle(SubscriptionManager $subscriptions): int
    {
        $due = Subscription::whereNotNull('scheduled_price_id')->where('scheduled_for', '<=', now())
            ->whereIn('status', ['active', 'trialing', 'past_due'])->get();

        foreach ($due as $sub) {
            try {
                $subscriptions->applyScheduled($sub);
                $this->line("Applied scheduled change to {$sub->paddle_id}");
            } catch (\Throwable $e) {
                report($e);
                $this->error("Could not change {$sub->paddle_id}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
