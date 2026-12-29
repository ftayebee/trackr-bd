<?php

namespace App\Services\Usage;

use App\Models\Container;
use App\Models\Workspace;
use App\Notifications\UsageLimitNotification;
use App\Support\PlatformEvents;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Sets an account's limit_state from the requests of all its containers this window: requests are one pool per
 * workspace. Free blocks at the block threshold; paid and comped accounts get a grace period first. Blocking is
 * always soft and lifts on upgrade or at the next window. Every container gets the account's state, and saving it
 * republishes the container's route.
 */
class LimitEvaluator
{
    public const RANK = ['ok' => 0, 'warn_80' => 1, 'warn_100' => 2, 'grace' => 3, 'blocked' => 4];

    /** A container is evaluated as part of its account. */
    public function evaluate(Workspace|Container $subject, ?CarbonInterface $now = null): void
    {
        $now ??= now();
        $w = $subject instanceof Container ? $subject->workspace()->first() : $subject;
        if (! $w) {
            return;
        }
        $w->loadMissing('plan');
        [$start, $end] = UsageWindow::for($w, $now);

        $previous = (string) $w->limit_state;
        if (! $w->period_started_at || ! $w->period_started_at->eq($start)) {
            $previous = 'ok';
            $w->grace_started_at = null;
        }

        $containers = $w->containers()->get();
        $byContainer = DB::table('usage_hourly')->whereIn('container_id', $containers->pluck('id'))
            ->where('hour', '>=', $start)->where('hour', '<', $end)
            ->groupBy('container_id')->selectRaw('container_id, SUM(requests) as requests')->pluck('requests', 'container_id');
        $requests = (int) $byContainer->sum();
        $limit = max(1, $w->requestLimit());
        $percent = $requests / $limit * 100;

        $warn = (int) Settings::get('limits.warn_percent');
        $warn2 = (int) Settings::get('limits.warn2_percent');
        $block = (int) Settings::get('limits.block_percent');
        $graceDays = (int) Settings::get('limits.grace_days');

        $state = match (true) {
            $percent >= $block => $this->overLimit($w, $now, $graceDays),
            $percent >= $warn2 => 'warn_100',
            $percent >= $warn => 'warn_80',
            default => 'ok',
        };
        if ($state !== 'grace' && $state !== 'blocked') {
            $w->grace_started_at = null;
        }

        $w->forceFill([
            'period_started_at' => $start,
            'period_ends_at' => $end,
            'period_requests' => $requests,
            'limit_state' => $state,
            // When this block began: the limit-reached SMS goes out once, shortly after. A block that was already
            // there keeps its time (none, if it predates this column).
            'blocked_at' => $state === 'blocked' ? ($previous === 'blocked' ? $w->blocked_at : $now) : null,
        ])->save();
        foreach ($containers as $c) {
            $c->forceFill([
                'period_started_at' => $start,
                'period_ends_at' => $end,
                'period_requests' => (int) ($byContainer[$c->id] ?? 0),
                'limit_state' => $state,
            ])->save();
        }

        if (self::RANK[$state] > (self::RANK[$previous] ?? 0)) {
            $this->notify($w, $state, (int) floor($percent), $end, $graceDays);
        }
    }

    private function overLimit(Workspace $w, CarbonInterface $now, int $graceDays): string
    {
        $free = $w->plan->isFree() && ! $w->comped_plan_id;
        if ($free) {
            return 'blocked';
        }
        $w->grace_started_at ??= $now;

        return $w->grace_started_at->copy()->addDays($graceDays)->lte($now) ? 'blocked' : 'grace';
    }

    private function notify(Workspace $w, string $state, int $percent, CarbonInterface $windowEnd, int $graceDays): void
    {
        $graceEnds = $state === 'grace' ? $w->grace_started_at->copy()->addDays($graceDays) : null;
        $recipients = $w->members()->wherePivotIn('role', ['owner', 'admin', 'developer'])->get();
        Notification::send($recipients, new UsageLimitNotification($w, $state, $percent, $windowEnd, $graceEnds));

        if ($state === 'blocked') {
            PlatformEvents::fire('usage.blocked', [
                'workspace' => $w->name,
                'percent' => $percent,
                'summary' => "{$w->name} is blocked at {$percent}% of {$w->plan->name}'s monthly requests.",
            ]);
        }
    }
}
