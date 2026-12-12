<?php

namespace App\Services\Usage;

use App\Models\Container;
use App\Notifications\UsageLimitNotification;
use App\Support\PlatformEvents;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Sets a container's limit_state from its requests this window. Free blocks at the block
 * threshold; paid and comped containers get a grace period first. Blocking is always soft
 * and lifts on upgrade or at the next window. Saving limit_state republishes the route.
 */
class LimitEvaluator
{
    public const RANK = ['ok' => 0, 'warn_80' => 1, 'warn_100' => 2, 'grace' => 3, 'blocked' => 4];

    public function evaluate(Container $c, ?CarbonInterface $now = null): void
    {
        $now ??= now();
        $c->loadMissing(['plan', 'workspace']);
        [$start, $end] = UsageWindow::for($c, $now);

        $previous = (string) $c->limit_state;
        if (! $c->period_started_at || ! $c->period_started_at->eq($start)) {
            $previous = 'ok';
            $c->grace_started_at = null;
        }

        $requests = (int) DB::table('usage_hourly')->where('container_id', $c->id)
            ->where('hour', '>=', $start)->where('hour', '<', $end)->sum('requests');
        $limit = max(1, (int) $c->plan->request_limit);
        $percent = $requests / $limit * 100;

        $warn = (int) Settings::get('limits.warn_percent');
        $warn2 = (int) Settings::get('limits.warn2_percent');
        $block = (int) Settings::get('limits.block_percent');
        $graceDays = (int) Settings::get('limits.grace_days');

        $state = match (true) {
            $percent >= $block => $this->overLimit($c, $now, $graceDays),
            $percent >= $warn2 => 'warn_100',
            $percent >= $warn => 'warn_80',
            default => 'ok',
        };
        if ($state !== 'grace' && $state !== 'blocked') {
            $c->grace_started_at = null;
        }

        $c->forceFill([
            'period_started_at' => $start,
            'period_ends_at' => $end,
            'period_requests' => $requests,
            'limit_state' => $state,
        ])->save();

        if (self::RANK[$state] > (self::RANK[$previous] ?? 0)) {
            $this->notify($c, $state, (int) floor($percent), $end, $graceDays);
        }
    }

    private function overLimit(Container $c, CarbonInterface $now, int $graceDays): string
    {
        $free = $c->plan->isFree() && ! $c->comped_plan_id;
        if ($free) {
            return 'blocked';
        }
        $c->grace_started_at ??= $now;

        return $c->grace_started_at->copy()->addDays($graceDays)->lte($now) ? 'blocked' : 'grace';
    }

    private function notify(Container $c, string $state, int $percent, CarbonInterface $windowEnd, int $graceDays): void
    {
        $graceEnds = $state === 'grace' ? $c->grace_started_at->copy()->addDays($graceDays) : null;
        $recipients = $c->workspace->members()->wherePivotIn('role', ['owner', 'admin', 'developer'])->get();
        Notification::send($recipients, new UsageLimitNotification($c, $state, $percent, $windowEnd, $graceEnds));

        if ($state === 'blocked') {
            PlatformEvents::fire('usage.blocked', [
                'workspace' => $c->workspace->name,
                'container' => $c->name,
                'percent' => $percent,
                'summary' => "{$c->workspace->name} / {$c->name} is blocked at {$percent}% of {$c->plan->name}'s monthly requests.",
            ]);
        }
    }
}
