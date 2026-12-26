<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Services\Usage\EventRollup;
use App\Services\Usage\UsageSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EventRollupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2027-03-15 12:30:00', 'UTC'));
    }

    private function container(): Container
    {
        [, $workspace] = $this->userWithWorkspace();

        return $this->makeContainer($workspace);
    }

    /** @param array<string, string> $counts */
    private function gatewayCounted(string $hour, array $counts): void
    {
        app(UsageSource::class)->hours['gw:events:'.$hour] = $counts;
    }

    /** @return array<int, array{string, string, string, int}> */
    private function rows(): array
    {
        return DB::table('usage_events_hourly')->orderBy('hour')->orderBy('event')->get()
            ->map(fn ($row) => [$row->container_id, $row->hour, $row->event, (int) $row->count])
            ->all();
    }

    public function test_it_copies_event_counts_for_known_containers(): void
    {
        $c = $this->container();
        $this->gatewayCounted('2027031512', [$c->public_id.'|page_view' => '120', $c->public_id.'|purchase' => '4']);
        $this->gatewayCounted('2027031510', [$c->public_id.'|page_view' => '30']);

        $this->artisan('usage:rollup')->assertSuccessful();

        $this->assertSame([
            [$c->id, '2027-03-15 10:00:00', 'page_view', 30],
            [$c->id, '2027-03-15 12:00:00', 'page_view', 120],
            [$c->id, '2027-03-15 12:00:00', 'purchase', 4],
        ], $this->rows());
    }

    public function test_running_twice_does_not_double_count(): void
    {
        $c = $this->container();
        $this->gatewayCounted('2027031512', [$c->public_id.'|page_view' => '5']);
        app(EventRollup::class)->run(now());
        $this->gatewayCounted('2027031512', [$c->public_id.'|page_view' => '8']);

        app(EventRollup::class)->run(now());

        $this->assertSame([[$c->id, '2027-03-15 12:00:00', 'page_view', 8]], $this->rows());
    }

    public function test_an_event_name_containing_a_pipe_is_kept_whole(): void
    {
        $c = $this->container();
        $this->gatewayCounted('2027031512', [$c->public_id.'|add|to|cart' => '2']);

        app(EventRollup::class)->run(now());

        $this->assertSame([[$c->id, '2027-03-15 12:00:00', 'add|to|cart', 2]], $this->rows());
    }

    public function test_event_names_differing_only_in_case_are_counted_apart(): void
    {
        $c = $this->container();
        $this->gatewayCounted('2027031512', [$c->public_id.'|Purchase' => '1', $c->public_id.'|purchase' => '6']);

        app(EventRollup::class)->run(now());

        $this->assertSame([
            [$c->id, '2027-03-15 12:00:00', 'Purchase', 1],
            [$c->id, '2027-03-15 12:00:00', 'purchase', 6],
        ], $this->rows());
    }

    public function test_counts_for_unknown_containers_are_skipped(): void
    {
        $c = $this->container();
        $this->gatewayCounted('2027031512', ['unknown99|page_view' => '9', $c->public_id.'|page_view' => '1']);

        app(EventRollup::class)->run(now());

        $this->assertSame([[$c->id, '2027-03-15 12:00:00', 'page_view', 1]], $this->rows());
    }

    public function test_a_field_without_a_separator_is_skipped_and_the_rest_is_copied(): void
    {
        $c = $this->container();
        $this->gatewayCounted('2027031512', ['garbage' => '7', $c->public_id.'|page_view' => '3']);
        $this->gatewayCounted('2027031511', [$c->public_id.'|page_view' => '2']);

        app(EventRollup::class)->run(now());

        $this->assertSame([
            [$c->id, '2027-03-15 11:00:00', 'page_view', 2],
            [$c->id, '2027-03-15 12:00:00', 'page_view', 3],
        ], $this->rows());
    }

    public function test_first_event_at_is_the_earliest_hour_with_an_event_for_that_container(): void
    {
        [$c, $other, $quiet] = [$this->container(), $this->container(), $this->container()];
        $this->gatewayCounted('2027031510', [$c->public_id.'|page_view' => '0']);
        $this->gatewayCounted('2027031511', [$c->public_id.'|page_view' => '2']);
        $this->gatewayCounted('2027031512', [$c->public_id.'|page_view' => '3', $other->public_id.'|page_view' => '1']);

        app(EventRollup::class)->run(now());

        $this->assertSame('2027-03-15T11:00:00Z', $c->fresh()->first_event_at?->toIso8601ZuluString());
        $this->assertSame('2027-03-15T12:00:00Z', $other->fresh()->first_event_at?->toIso8601ZuluString());
        $this->assertNull($quiet->fresh()->first_event_at);
    }

    public function test_first_event_at_does_not_move_with_later_runs_or_pruning(): void
    {
        $c = $this->container();
        $this->gatewayCounted('2027031512', [$c->public_id.'|page_view' => '1']);
        app(EventRollup::class)->run(now());

        $this->travelTo(CarbonImmutable::parse('2027-07-15 12:30:00', 'UTC'));
        $this->gatewayCounted('2027071512', [$c->public_id.'|page_view' => '5']);
        app(EventRollup::class)->run(now());

        $this->assertSame([[$c->id, '2027-07-15 12:00:00', 'page_view', 5]], $this->rows(), 'the first rows are pruned');
        $this->assertSame('2027-03-15T12:00:00Z', $c->fresh()->first_event_at?->toIso8601ZuluString());
    }

    public function test_the_migration_fills_first_event_at_from_the_rows_already_counted(): void
    {
        [$c, $quiet] = [$this->container(), $this->container()];
        DB::table('usage_events_hourly')->insert([
            ['container_id' => $c->id, 'hour' => '2027-03-02 09:00:00', 'event' => 'purchase', 'count' => 1],
            ['container_id' => $c->id, 'hour' => '2027-03-01 08:00:00', 'event' => 'page_view', 'count' => 2],
        ]);

        (require database_path('migrations/2026_12_26_103139_add_first_event_at_to_containers.php'))->backfill();

        $this->assertSame('2027-03-01T08:00:00Z', $c->fresh()->first_event_at?->toIso8601ZuluString());
        $this->assertNull($quiet->fresh()->first_event_at);
    }

    public function test_rows_older_than_100_days_are_pruned(): void
    {
        $c = $this->container();
        DB::table('usage_events_hourly')->insert([
            ['container_id' => $c->id, 'hour' => '2026-12-05 11:00:00', 'event' => 'page_view', 'count' => 1],
            ['container_id' => $c->id, 'hour' => '2026-12-05 13:00:00', 'event' => 'page_view', 'count' => 2],
        ]);

        app(EventRollup::class)->run(now());

        $this->assertSame([[$c->id, '2026-12-05 13:00:00', 'page_view', 2]], $this->rows());
    }
}
