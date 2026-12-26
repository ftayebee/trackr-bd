<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Region;
use App\Models\User;
use App\Models\Workspace;
use App\Support\HostName;
use Carbon\CarbonImmutable;
use Database\Seeders\MarketingDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MarketingDemoSeederTest extends TestCase
{
    public function test_seeds_the_example_store_idempotently_without_dispatching_jobs(): void
    {
        Queue::fake();

        $this->seed(MarketingDemoSeeder::class);
        $this->seed(MarketingDemoSeeder::class);

        $this->assertSame(1, Workspace::where('name', 'Example Store')->count());
        $workspace = Workspace::where('name', 'Example Store')->firstOrFail();

        $this->assertSame(2, $workspace->containers()->count());
        $this->assertSame(0, $workspace->containers()->whereNull('api_key_hint')->count());
        $this->assertSame('active', Domain::where('host', 'data.example.com')->firstOrFail()->status->value);
        $this->assertSame('proxied_detected', Domain::where('host', 'track.example.org')->firstOrFail()->status->value);
        $this->assertSame(1, Domain::where('kind', 'builtin')->whereHas('container', fn ($q) => $q->where('name', 'Example Store (web)'))->count());

        $roles = $workspace->members()->get()->map(fn ($m) => $m->pivot->role)->sort()->values()->all();
        $this->assertSame(['admin', 'billing', 'developer', 'owner', 'viewer'], $roles);
        $this->assertSame('marketing@trackr.test', $workspace->owner->email);

        Queue::assertNothingPushed();

        $withTwoFactor = User::all()->filter->hasTwoFactorEnabled()->pluck('email')->sort()->values()->all();
        $this->assertSame(['nadia@example.com', 'sam@example.com', 'tariq@example.com'], $withTwoFactor);
    }

    public function test_moves_demo_containers_to_the_global_region_so_no_city_is_shown(): void
    {
        $this->seed(MarketingDemoSeeder::class);
        $web = Workspace::where('name', 'Example Store')->firstOrFail()->containers()->where('name', 'Example Store (web)')->firstOrFail();
        // As an earlier version of the seeder left it: a city region, with that region's built-in hostname.
        $europe = Region::where('code', 'eu')->firstOrFail();
        $web->forceFill(['region_id' => $europe->id])->saveQuietly();
        Domain::where('container_id', $web->id)->where('kind', 'builtin')->firstOrFail()
            ->forceFill(['host' => "{$web->public_id}.{$europe->ingress_host}"])->saveQuietly();

        $this->seed(MarketingDemoSeeder::class);

        $global = Region::where('code', 'global')->firstOrFail();
        foreach (Workspace::where('name', 'Example Store')->firstOrFail()->containers()->with(['region', 'domains'])->get() as $container) {
            $this->assertSame('global', $container->region->code);
            $this->assertSame([$container->builtinHost()], $container->domains->where('kind', 'builtin')->pluck('host')->all());
            $this->assertSame([$global->ingress_host], $container->domains->pluck('expected_target')->unique()->values()->all());
        }
    }

    public function test_seeds_thirty_days_of_usage_for_the_dashboard_charts(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-26 10:30:00', 'UTC'));
        $this->seed(MarketingDemoSeeder::class);
        $workspace = Workspace::where('name', 'Example Store')->firstOrFail();

        $res = $this->actingAs($workspace->owner)->getJson("/api/v1/workspaces/{$workspace->id}/usage")->assertOk();

        $res->assertJsonCount(30, 'data.requests')->assertJsonCount(9, 'data.events')
            ->assertJsonPath('data.events_since', '2027-02-25T00:00:00Z');
        $this->assertGreaterThan(0, min($res->json('data.requests.*.count')));
        $this->assertSame(
            ['page_view', 'user_engagement', 'scroll', 'session_start', 'view_item', 'add_to_cart', 'first_visit', 'begin_checkout', '(other)'],
            $res->json('data.events.*.name'),
        );

        $main = $workspace->containers()->where('name', 'Example Store (web)')->firstOrFail();
        $mainResponse = $this->getJson("/api/v1/workspaces/{$workspace->id}/usage?container={$main->id}")->assertOk();
        // Today is still running, so only the 29 full days have a whole day's purchases.
        $fullDays = array_slice($mainResponse->json('data.purchases.*.count'), 0, 29);
        $this->assertGreaterThanOrEqual(20, min($fullDays));
        $this->assertLessThanOrEqual(45, max($fullDays));
        $this->assertGreaterThan($mainResponse->json('data.purchases_total'), $res->json('data.purchases_total'));
    }

    public function test_the_accounts_month_is_healthy_and_matches_the_hourly_rows(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-26 10:30:00', 'UTC'));
        $this->seed(MarketingDemoSeeder::class);
        $workspace = Workspace::where('name', 'Example Store')->firstOrFail();
        $containerIds = $workspace->containers()->pluck('id');

        $thisMonth = (int) DB::table('usage_hourly')->whereIn('container_id', $containerIds)
            ->where('hour', '>=', '2027-03-01 00:00:00')->sum('requests');

        $this->assertSame($thisMonth, $workspace->period_requests);
        $this->assertSame($thisMonth, (int) $workspace->containers()->sum('period_requests'));
        $this->assertGreaterThanOrEqual(0.55, $thisMonth / $workspace->requestLimit());
        $this->assertLessThanOrEqual(0.70, $thisMonth / $workspace->requestLimit());
        $this->assertSame('ok', $workspace->limit_state);

        $hoursWithMoreEventsThanRequests = DB::table('usage_hourly as r')
            ->join('usage_events_hourly as e', fn ($join) => $join->on('e.container_id', 'r.container_id')->on('e.hour', 'r.hour'))
            ->groupBy('r.container_id', 'r.hour', 'r.requests')
            ->havingRaw('SUM(e.count) > r.requests')
            ->get(['r.hour']);
        $this->assertCount(0, $hoursWithMoreEventsThanRequests);
    }

    public function test_seeding_usage_again_changes_nothing(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-26 10:30:00', 'UTC'));
        $snapshot = fn (): array => [
            DB::table('usage_hourly')->orderBy('container_id')->orderBy('hour')->get()->toJson(),
            DB::table('usage_events_hourly')->orderBy('container_id')->orderBy('hour')->orderBy('event')->get()->toJson(),
            Workspace::where('name', 'Example Store')->firstOrFail()->period_requests,
        ];
        $this->seed(MarketingDemoSeeder::class);
        $first = $snapshot();

        $this->seed(MarketingDemoSeeder::class);

        $this->assertSame($first, $snapshot());
    }

    public function test_a_later_run_drops_the_days_that_left_the_range(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-26 10:30:00', 'UTC'));
        $this->seed(MarketingDemoSeeder::class);

        $this->travelTo(CarbonImmutable::parse('2027-03-27 10:30:00', 'UTC'));
        $this->seed(MarketingDemoSeeder::class);

        foreach (['usage_hourly', 'usage_events_hourly'] as $table) {
            $this->assertSame('2027-02-26 00:00:00', (string) DB::table($table)->min('hour'), $table);
        }
        $this->assertSame(
            ['2027-02-26T00:00:00Z', '2027-02-26T00:00:00Z'],
            Workspace::where('name', 'Example Store')->firstOrFail()->containers->map(fn ($c) => $c->first_event_at?->toIso8601ZuluString())->all(),
        );
    }

    public function test_the_proxied_domain_shows_what_public_resolvers_would_see(): void
    {
        $this->seed(MarketingDemoSeeder::class);

        $resolvers = Domain::where('host', 'track.example.org')->firstOrFail()->observed['resolvers'];

        $this->assertSame(['cloudflare', 'google'], array_keys($resolvers));
        foreach ($resolvers as $seen) {
            $this->assertSame('proxied', $seen['verdict']);
            $this->assertNotEmpty($seen['a']);
            foreach ($seen['a'] as $ip) {
                $this->assertTrue(HostName::ipInCidrs($ip, config('platform.cloudflare_ipv4_ranges')), $ip);
            }
        }
    }

    public function test_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(\RuntimeException::class);
        (new MarketingDemoSeeder)->run();
    }
}
