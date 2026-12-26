<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The workspace's requests, events and purchases per UTC day, for the dashboard charts. */
class UsageController extends Controller
{
    private const TOP_EVENTS = 8;

    private const OTHER = '(other)';

    /**
     * Series cover the requested days; events_since is when the first event was ever counted for the containers
     * in scope, whatever the range.
     */
    public function __invoke(Request $request, Workspace $workspace): JsonResponse
    {
        $this->authorize('view', $workspace);
        $input = $request->validate([
            'days' => ['nullable', Rule::in(['7', '30', '90'])],
            'container' => ['nullable', 'string'],
        ]);

        $days = (int) ($input['days'] ?? 30);
        $columns = ['id', 'first_event_at'];
        $containers = isset($input['container'])
            ? collect([$workspace->containers()->findOrFail($input['container'], $columns)])
            : $workspace->containers()->get($columns);

        $to = CarbonImmutable::now('UTC')->startOfDay();
        $from = $to->subDays($days - 1);
        $inRange = fn (string $table): Builder => DB::table($table)
            ->whereIn('container_id', $containers->pluck('id'))
            ->where('hour', '>=', $from)
            ->where('hour', '<', $to->addDay());

        $requests = $this->daily($inRange('usage_hourly'), 'requests', $from, $days);
        $purchases = $this->daily($inRange('usage_events_hourly')->where('event', 'purchase'), 'count', $from, $days);
        $events = $this->events($inRange('usage_events_hourly'));

        return response()->json(['data' => [
            'days' => $days,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'requests' => $requests,
            'requests_total' => $requests->sum('count'),
            'events' => $this->foldOther($events),
            'events_total' => $events->sum('count'),
            'purchases' => $purchases,
            'purchases_total' => $purchases->sum('count'),
            'events_since' => $containers->min('first_event_at')?->toIso8601ZuluString(),
        ]]);
    }

    /**
     * One entry for every day of the range, oldest first, zero where nothing was counted.
     *
     * @return Collection<int, array{date: string, count: int}>
     */
    private function daily(Builder $query, string $column, CarbonImmutable $from, int $days): Collection
    {
        $totals = $query->selectRaw("DATE(hour) as date, SUM({$column}) as total")->groupBy('date')->pluck('total', 'date');

        return Collection::times($days, function (int $day) use ($from, $totals): array {
            $date = $from->addDays($day - 1)->toDateString();

            return ['date' => $date, 'count' => (int) ($totals[$date] ?? 0)];
        });
    }

    /**
     * Every event name counted, most frequent first.
     *
     * @return Collection<int, array{name: string, count: int}>
     */
    private function events(Builder $query): Collection
    {
        return $query->selectRaw('event, SUM(count) as total')->groupBy('event')->orderByDesc('total')->orderBy('event')->get()
            ->map(fn (object $row): array => ['name' => $row->event, 'count' => (int) $row->total]);
    }

    /**
     * The most frequent names, then one "(other)" entry for the rest. The gateway counts its own
     * overflow under "(other)" too, so that row joins the remainder instead of being listed twice.
     *
     * @param  Collection<int, array{name: string, count: int}>  $events
     * @return Collection<int, array{name: string, count: int}>
     */
    private function foldOther(Collection $events): Collection
    {
        if ($events->count() <= self::TOP_EVENTS) {
            return $events;
        }

        $top = $events->take(self::TOP_EVENTS)->reject(fn (array $event): bool => $event['name'] === self::OTHER)->values();

        return $top->push(['name' => self::OTHER, 'count' => $events->sum('count') - $top->sum('count')]);
    }
}
