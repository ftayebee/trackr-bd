<?php

namespace App\Services\Usage;

use App\Models\Container;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Copies the gateway's hourly event counts into usage_events_hourly (set, not add, so
 * re-runs are safe), notes on each container when its events were first counted, and drops
 * rows older than the retention period. Hours go oldest first, so that note is the earliest one.
 */
class EventRollup
{
    private const RETENTION_DAYS = 100;

    public function __construct(private readonly UsageSource $source) {}

    public function run(CarbonInterface $now): void
    {
        $now = CarbonImmutable::instance($now)->utc();

        foreach ([2, 1, 0] as $hoursAgo) {
            $this->copyHour($now->startOfHour()->subHours($hoursAgo));
        }

        DB::table('usage_events_hourly')->where('hour', '<', $now->subDays(self::RETENTION_DAYS))->delete();
    }

    /** Fields are "<public id>|<event>"; the event name may itself contain "|". A field without one is skipped. */
    private function copyHour(CarbonImmutable $hour): void
    {
        $counts = [];
        foreach ($this->source->hour('gw:events:'.$hour->format('YmdH')) as $field => $count) {
            if (! str_contains($field, '|')) {
                continue;
            }
            [$publicId, $event] = explode('|', $field, 2);
            $counts[$publicId][$event] = (int) $count;
        }
        if (! $counts) {
            return;
        }

        $rows = [];
        $counted = [];
        foreach (Container::whereIn('public_id', array_keys($counts))->pluck('id', 'public_id') as $publicId => $id) {
            foreach ($counts[$publicId] as $event => $count) {
                $rows[] = ['container_id' => $id, 'hour' => $hour, 'event' => (string) $event, 'count' => $count];
            }
            if (array_sum($counts[$publicId]) > 0) {
                $counted[] = $id;
            }
        }

        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('usage_events_hourly')->upsert($chunk, ['container_id', 'hour', 'event'], ['count']);
        }
        if ($counted) {
            Container::whereIn('id', $counted)->whereNull('first_event_at')->update(['first_event_at' => $hour]);
        }
    }
}
