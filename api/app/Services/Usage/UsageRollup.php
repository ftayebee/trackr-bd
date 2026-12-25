<?php

namespace App\Services\Usage;

use App\Models\Container;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Copies the gateway's hourly counters into usage_hourly (set, not add, so re-runs are safe),
 * then re-evaluates limits for accounts whose usage changed, whose window ended, or that are
 * in grace (a blocked account gets no traffic, so the reset must not wait for traffic).
 */
class UsageRollup
{
    public function __construct(private readonly UsageSource $source, private readonly LimitEvaluator $limits) {}

    public function run(CarbonInterface $now): void
    {
        $now = CarbonImmutable::instance($now)->utc();
        $changed = [];

        for ($i = 0; $i < 3; $i++) {
            $hour = $now->startOfHour()->subHours($i);
            $counts = $this->source->hour('gw:usage:'.$hour->format('YmdH'));
            if (! $counts) {
                continue;
            }
            $ids = Container::whereIn('public_id', array_keys($counts))->pluck('id', 'public_id');
            $existing = DB::table('usage_hourly')->where('hour', $hour)->whereIn('container_id', $ids->values())->pluck('requests', 'container_id');

            $rows = [];
            foreach ($ids as $publicId => $id) {
                $requests = (int) $counts[$publicId];
                if ((int) ($existing[$id] ?? -1) !== $requests) {
                    $rows[] = ['container_id' => $id, 'hour' => $hour, 'requests' => $requests];
                    $changed[$id] = true;
                }
            }
            if ($rows) {
                DB::table('usage_hourly')->upsert($rows, ['container_id', 'hour'], ['requests']);
            }
            $seen = $ids->filter(fn ($id, $publicId) => (int) $counts[$publicId] > 0)->values();
            if ($seen->isNotEmpty()) {
                // The first hour with traffic, not "now": a late rollup still reports when it began.
                Container::whereIn('id', $seen)->whereNull('first_request_at')->update(['first_request_at' => $hour]);
            }
        }

        $changedWorkspaces = Container::whereIn('id', array_keys($changed))->distinct()->pluck('workspace_id');
        $due = Workspace::query()
            ->where(fn ($q) => $q->whereIn('id', $changedWorkspaces)
                ->orWhere('period_ends_at', '<=', $now)
                ->orWhereIn('limit_state', ['grace', 'blocked'])
                ->orWhere(fn ($q) => $q->whereNull('period_ends_at')->whereHas('containers')))
            ->with('plan')
            ->get();

        foreach ($due as $workspace) {
            $this->limits->evaluate($workspace, $now);
        }
    }
}
