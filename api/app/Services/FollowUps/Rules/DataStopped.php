<?php

namespace App\Services\FollowUps\Rules;

use App\Enums\ContainerStatus;
use App\Enums\DomainStatus;
use App\Models\Container;
use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRule;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Owners;
use App\Services\FollowUps\Steps;
use App\Services\FollowUps\Timing;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A running container that was receiving requests has had none for 48 hours (unless the admin panel says
 * otherwise), and we know no reason: it is
 * not paused, not blocked for usage, not suspended, none of its domains is disconnected or unrouted, and our
 * own request counting was working. A container that
 * only ever saw a trickle (under 50 requests in its last active week) is not reported. Each silence alerts
 * once; traffic that comes back and stops again is a new silence.
 */
class DataStopped implements FollowUpRule
{
    private const MIN_REQUESTS = 50;

    private const DAYS_COUNTED = 7;

    public function due(CarbonInterface $now): iterable
    {
        $quiet = Timing::dataStoppedHours();
        // usage_hourly holds UTC hours. With the default 48 hours, the last busy hour ended 48 to 96 hours ago.
        $utc = Carbon::instance($now)->utc();
        // If fewer than half the hours of that silence have a counted request from anyone, our own gateway or rollup
        // was down: saying "check your site" to every customer would be wrong.
        $countedHours = DB::table('usage_hourly')->where('requests', '>', 0)
            ->where('hour', '>', $utc->copy()->subHours($quiet)->toDateTimeString())
            ->distinct()->count('hour');
        if ($countedHours < intdiv($quiet, 2)) {
            return;
        }
        $newest = $utc->copy()->subHours($quiet + 1);
        $lastHours = DB::table('usage_hourly')
            ->where('requests', '>', 0)
            ->where('hour', '>', $utc->copy()->subHours($quiet + Steps::WINDOW_HOURS + 1)->toDateTimeString())
            ->groupBy('container_id')
            ->havingRaw('MAX(hour) <= ?', [$newest->toDateTimeString()])
            ->selectRaw('container_id, MAX(hour) AS last_hour')
            ->pluck('last_hour', 'container_id');

        foreach ($lastHours->chunk(200) as $chunk) {
            $containers = Container::query()->whereKey($chunk->keys())
                ->where('status', ContainerStatus::Running)->whereNotNull('first_request_at')
                ->where(fn ($query) => $query->whereNull('limit_state')->orWhere('limit_state', '!=', 'blocked'))
                ->whereHas('workspace', fn ($query) => $query->whereNull('suspended_at')
                    ->where(fn ($state) => $state->whereNull('limit_state')->orWhere('limit_state', '!=', 'blocked')))
                ->whereDoesntHave('domains', fn ($query) => $query->whereNotNull('failing_since')->orWhere('status', DomainStatus::OverLimit))
                ->with('workspace.owner')->get();
            foreach ($containers as $container) {
                $owner = $container->workspace->owner;
                $last = Carbon::parse($chunk[$container->id], 'UTC')->addHour();
                if (! Owners::includes($owner) || ! Steps::within($last->copy()->addHours($quiet), $now)) {
                    continue;
                }
                $requests = (int) DB::table('usage_hourly')->where('container_id', $container->id)
                    ->where('hour', '>=', $last->copy()->subDays(self::DAYS_COUNTED)->toDateTimeString())
                    ->where('hour', '<', $last->toDateTimeString())->sum('requests');
                if ($requests >= self::MIN_REQUESTS) {
                    yield new Due($owner, 'data_stopped', "container:{$container->id}:{$last->timestamp}",
                        channels: ['email', 'sms'],
                        params: ['container' => $container->name, 'url' => Links::app("/containers/{$container->id}")]);
                }
            }
        }
    }
}
