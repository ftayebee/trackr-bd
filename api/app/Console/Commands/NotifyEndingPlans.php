<?php

namespace App\Console\Commands;

use App\Models\GatewaySubscription;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Services\Billing\PlanNotices;
use App\Services\Billing\SubscriptionMapper;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('plans:notify-ending')]
#[Description('Email billing contacts when an account\'s paid plan ends within 3 days')]
class NotifyEndingPlans extends Command
{
    public function handle(PlanNotices $notices): int
    {
        $from = now();
        $until = now()->addDays(3);
        /** @var array<string, array{0: CarbonInterface, 1: string}> $ending workspace id => [ends at, source] */
        $ending = [];
        $consider = function (string $id, CarbonInterface $at, string $source) use (&$ending) {
            if (! isset($ending[$id]) || $at->lt($ending[$id][0])) {
                $ending[$id] = [$at, $source];
            }
        };

        Workspace::query()->whereNotNull('comped_plan_id')->whereBetween('comped_until', [$from, $until])
            ->get(['id', 'comped_until'])->each(fn (Workspace $w) => $consider($w->id, $w->comped_until, 'comp'));

        GatewaySubscription::query()->whereIn('status', GatewaySubscription::LIVE)->where('cancel_at_period_end', true)
            ->whereBetween('current_period_end', [$from, $until])
            ->get(['workspace_id', 'current_period_end'])->each(fn (GatewaySubscription $s) => $consider($s->workspace_id, $s->current_period_end, 'cancelled'));

        Subscription::query()->where('type', 'like', 'workspace:%')->whereIn('status', SubscriptionMapper::LIVE)
            ->whereBetween('ends_at', [$from, $until])
            ->get(['type', 'ends_at'])->each(function (Subscription $s) use ($consider) {
                $consider(substr($s->type, strlen('workspace:')), $s->ends_at, 'cancelled');
            });

        $sent = 0;
        Workspace::query()->whereKey(array_keys($ending))->each(function (Workspace $w) use ($ending, $notices, &$sent) {
            [$at, $source] = $ending[$w->id];
            $sent += (int) $notices->endingSoon($w, $at, $source);
        });

        $this->info("Sent {$sent} plan-ending notice(s).");

        return self::SUCCESS;
    }
}
