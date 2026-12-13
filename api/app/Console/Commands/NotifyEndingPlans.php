<?php

namespace App\Console\Commands;

use App\Models\Container;
use App\Models\GatewaySubscription;
use App\Models\Subscription;
use App\Services\Billing\PlanNotices;
use App\Services\Billing\SubscriptionMapper;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('plans:notify-ending')]
#[Description('Email billing contacts when a container\'s paid plan ends within 3 days')]
class NotifyEndingPlans extends Command
{
    public function handle(PlanNotices $notices): int
    {
        $from = now();
        $until = now()->addDays(3);
        /** @var array<string, array{0: CarbonInterface, 1: string}> $ending container id => [ends at, source] */
        $ending = [];
        $consider = function (string $id, CarbonInterface $at, string $source) use (&$ending) {
            if (! isset($ending[$id]) || $at->lt($ending[$id][0])) {
                $ending[$id] = [$at, $source];
            }
        };

        Container::query()->whereNotNull('comped_plan_id')->whereBetween('comped_until', [$from, $until])
            ->get(['id', 'comped_until'])->each(fn (Container $c) => $consider($c->id, $c->comped_until, 'comp'));

        GatewaySubscription::query()->whereIn('status', GatewaySubscription::LIVE)->where('cancel_at_period_end', true)
            ->whereBetween('current_period_end', [$from, $until])
            ->get(['container_id', 'current_period_end'])->each(fn (GatewaySubscription $s) => $consider($s->container_id, $s->current_period_end, 'cancelled'));

        Subscription::query()->where('type', 'like', 'container:%')->whereIn('status', SubscriptionMapper::LIVE)
            ->whereBetween('ends_at', [$from, $until])
            ->get(['type', 'ends_at'])->each(function (Subscription $s) use ($consider) {
                $consider(substr($s->type, strlen('container:')), $s->ends_at, 'cancelled');
            });

        $sent = 0;
        Container::query()->whereKey(array_keys($ending))->with('workspace')->each(function (Container $c) use ($ending, $notices, &$sent) {
            [$at, $source] = $ending[$c->id];
            $sent += (int) $notices->endingSoon($c, $at, $source);
        });

        $this->info("Sent {$sent} plan-ending notice(s).");

        return self::SUCCESS;
    }
}
