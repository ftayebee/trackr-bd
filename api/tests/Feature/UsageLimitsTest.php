<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Models\Container;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\UsageLimitNotification;
use App\Services\Billing\BillingAccounts;
use App\Services\Billing\SubscriptionMapper;
use App\Services\Gateway\RouteBus;
use App\Services\Usage\InMemoryUsageSource;
use App\Services\Usage\LimitEvaluator;
use App\Services\Usage\UsageRollup;
use App\Services\Usage\UsageSource;
use App\Services\Usage\UsageWindow;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class UsageLimitsTest extends TestCase
{
    private Workspace $ws;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2027-03-15 12:00:00', 'UTC'));
        [$this->owner, $this->ws] = $this->userWithWorkspace();
    }

    /** Usage recorded straight into usage_hourly, as the rollup would. */
    private function usage(Container $c, int $requests, ?string $hour = null): void
    {
        DB::table('usage_hourly')->updateOrInsert(
            ['container_id' => $c->id, 'hour' => $hour ?? now()->startOfHour()],
            ['requests' => $requests],
        );
    }

    private function limitTo(string $plan, int $limit): void
    {
        Plan::where('code', $plan)->update(['request_limit' => $limit]);
    }

    private function paid(Container $c, string $plan = 'pro', ?string $createdAt = null): void
    {
        $account = app(BillingAccounts::class)->forWorkspace($this->ws);
        PlanPrice::where('plan_id', Plan::where('code', $plan)->value('id'))->where('interval', 'month')->update(['paddle_price_id' => "pri_{$plan}_m"]);
        $sub = $account->subscriptions()->create(['type' => $c->workspace->subscriptionType(), 'paddle_id' => 'sub_'.$c->public_id, 'status' => 'active']);
        $sub->forceFill(['created_at' => $createdAt ?? now()->subMonths(2)])->save();
        $sub->items()->create(['product_id' => 'pro_x', 'price_id' => "pri_{$plan}_m", 'status' => 'active', 'quantity' => 1]);
        $c->workspace->forceFill(['plan_id' => Plan::where('code', $plan)->value('id'), 'billing_account_id' => $account->id])->save();
        $c->forceFill(['plan_id' => Plan::where('code', $plan)->value('id')])->save();
    }

    private function evaluate(Container $c): Container
    {
        app(LimitEvaluator::class)->evaluate($c->fresh());

        return $c->fresh();
    }

    public function test_rollup_sets_hourly_from_redis_idempotently(): void
    {
        $c = $this->makeContainer($this->ws);
        $source = app(UsageSource::class);
        $this->assertInstanceOf(InMemoryUsageSource::class, $source);
        $source->hours['gw:usage:2027031512'] = [$c->public_id => '120', 'unknown99' => '5'];
        $source->hours['gw:usage:2027031511'] = [$c->public_id => '30'];

        app(UsageRollup::class)->run(now());
        app(UsageRollup::class)->run(now());

        $this->assertSame(150, (int) DB::table('usage_hourly')->where('container_id', $c->id)->sum('requests'));
        $this->assertSame(2, DB::table('usage_hourly')->count());
        $this->assertSame(150, (int) $c->fresh()->period_requests);
    }

    public function test_rollup_command_runs(): void
    {
        $c = $this->makeContainer($this->ws);
        app(UsageSource::class)->hours['gw:usage:2027031512'] = [$c->public_id => '7'];

        $this->artisan('usage:rollup')->assertSuccessful();

        $this->assertSame(7, (int) $c->fresh()->period_requests);
    }

    public function test_window_calendar_month_for_free(): void
    {
        $c = $this->makeContainer($this->ws);

        [$start, $end] = UsageWindow::for($c->workspace, now());

        $this->assertSame('2027-03-01 00:00:00', $start->toDateTimeString());
        $this->assertSame('2027-04-01 00:00:00', $end->toDateTimeString());
    }

    public function test_window_anchored_monthly_for_paid_annual(): void
    {
        $c = $this->makeContainer($this->ws);
        $this->paid($c, 'pro', '2027-01-31 09:00:00');

        [$start, $end] = UsageWindow::for($c->workspace->fresh(), CarbonImmutable::parse('2027-02-28 12:00:00'));
        $this->assertSame('2027-02-28', $start->toDateString());
        $this->assertSame('2027-03-31', $end->toDateString());

        [$start, $end] = UsageWindow::for($c->workspace->fresh(), CarbonImmutable::parse('2027-02-27 12:00:00'));
        $this->assertSame('2027-01-31', $start->toDateString());
        $this->assertSame('2027-02-28', $end->toDateString());
    }

    public function test_thresholds_warn_80_warn_100(): void
    {
        $this->limitTo('free', 1000);
        $c = $this->makeContainer($this->ws);

        $this->usage($c, 799);
        $this->assertSame('ok', $this->evaluate($c)->limit_state);
        $this->usage($c, 800);
        $this->assertSame('warn_80', $this->evaluate($c)->limit_state);
        $this->usage($c, 1000);
        $this->assertSame('warn_100', $this->evaluate($c)->limit_state);
        $this->assertSame(1000, (int) $c->fresh()->period_requests);
    }

    public function test_free_blocks_at_110(): void
    {
        $this->limitTo('free', 1000);
        $c = $this->makeContainer($this->ws);

        $this->usage($c, 1100);

        $this->assertSame('blocked', $this->evaluate($c)->limit_state);
    }

    public function test_blocked_at_is_set_when_blocking_starts_and_cleared_when_it_lifts(): void
    {
        $this->limitTo('free', 1000);
        $c = $this->makeContainer($this->ws);
        $this->usage($c, 1100);

        $this->evaluate($c);
        $blockedAt = $this->ws->fresh()->blocked_at;
        $this->assertTrue(now()->equalTo($blockedAt));

        $this->travel(2)->hours();
        $this->evaluate($c);
        $this->assertTrue($blockedAt->equalTo($this->ws->fresh()->blocked_at));

        $this->limitTo('free', 100000);
        $this->evaluate($c);
        $this->assertNull($this->ws->fresh()->blocked_at);
    }

    public function test_a_block_that_predates_the_record_gets_no_block_time(): void
    {
        $this->limitTo('free', 1000);
        $c = $this->makeContainer($this->ws);
        $this->usage($c, 1100);
        $this->evaluate($c);
        $this->ws->forceFill(['blocked_at' => null])->save();

        $this->evaluate($c);

        $this->assertSame('blocked', $this->ws->fresh()->limit_state);
        $this->assertNull($this->ws->fresh()->blocked_at);
    }

    public function test_paid_enters_grace_then_blocks_after_grace_days(): void
    {
        $this->limitTo('pro', 1000);
        $c = $this->makeContainer($this->ws);
        $this->paid($c);

        $this->usage($c, 1200);
        $c = $this->evaluate($c);
        $this->assertSame('grace', $c->limit_state);
        $this->assertNotNull($c->workspace->fresh()->grace_started_at);

        $this->travel(2)->days();
        $this->assertSame('grace', $this->evaluate($c)->limit_state);
        $this->travel(1)->days();
        $this->assertSame('blocked', $this->evaluate($c)->limit_state);
    }

    public function test_comped_container_gets_grace(): void
    {
        $this->limitTo('business', 1000);
        $c = $this->makeContainer($this->ws, 'eu', 'business');
        $c->workspace->forceFill(['comped_plan_id' => $c->plan_id])->save();

        $this->usage($c, 5000);

        $this->assertSame('grace', $this->evaluate($c)->limit_state);
    }

    public function test_upgrade_unblocks_immediately(): void
    {
        $this->limitTo('free', 1000);
        $c = $this->makeContainer($this->ws);
        $this->usage($c, 1500);
        $this->assertSame('blocked', $this->evaluate($c)->limit_state);

        // The subscription mapper moves the container to Pro; limits are re-evaluated at once.
        $this->paid($c, 'pro');
        $sub = Subscription::where('type', $c->workspace->subscriptionType())->sole();
        $c->workspace->forceFill(['plan_id' => Plan::default()->id])->save();
        app(SubscriptionMapper::class)->map($c->workspace->fresh(), $sub);

        $c = $c->fresh();
        $this->assertSame('pro', $c->plan->code);
        $this->assertSame('ok', $c->limit_state);
        $this->assertNull($c->workspace->fresh()->grace_started_at);
    }

    public function test_plan_limit_raise_by_admin_unblocks(): void
    {
        $this->limitTo('free', 1000);
        $c = $this->makeContainer($this->ws);
        $this->usage($c, 1500);
        $this->assertSame('blocked', $this->evaluate($c)->limit_state);
        $this->actingAs($this->platformAdmin());

        $this->patchJson('/api/v1/admin/plans/'.Plan::default()->id, ['request_limit' => 100000])->assertOk();

        $this->assertSame('ok', $c->fresh()->limit_state);
    }

    public function test_comp_unblocks(): void
    {
        $this->limitTo('free', 1000);
        $c = $this->makeContainer($this->ws);
        $this->usage($c, 1500);
        $this->assertSame('blocked', $this->evaluate($c)->limit_state);
        $this->actingAs($this->platformAdmin());

        $this->postJson("/api/v1/admin/customers/{$c->workspace_id}/comp", ['plan' => 'business'])->assertOk();

        $this->assertSame('ok', $c->fresh()->limit_state);
    }

    public function test_new_window_unblocks(): void
    {
        $this->limitTo('free', 1000);
        $c = $this->makeContainer($this->ws);
        $this->usage($c, 1500);
        $this->assertSame('blocked', $this->evaluate($c)->limit_state);

        // No new traffic reaches a blocked container; the rollup still re-checks it at the reset.
        $this->travelTo(CarbonImmutable::parse('2027-04-01 00:05:00', 'UTC'));
        app(UsageRollup::class)->run(now());

        $c = $c->fresh();
        $this->assertSame('ok', $c->limit_state);
        $this->assertSame(0, (int) $c->period_requests);
        $this->assertSame('2027-04-01 00:00:00', $c->period_started_at->toDateTimeString());
    }

    public function test_notification_only_on_escalation(): void
    {
        $this->limitTo('free', 1000);
        $c = $this->makeContainer($this->ws);
        $dev = User::factory()->create();
        $this->ws->addMember($dev, WorkspaceRole::Developer);
        $viewer = User::factory()->create();
        $this->ws->addMember($viewer, WorkspaceRole::Viewer);

        $this->usage($c, 850);
        $this->evaluate($c);
        $this->usage($c, 900);
        $this->evaluate($c);
        $this->evaluate($c);

        Notification::assertSentToTimes($this->owner, UsageLimitNotification::class, 1);
        Notification::assertSentToTimes($dev, UsageLimitNotification::class, 1);
        Notification::assertNotSentTo($viewer, UsageLimitNotification::class);

        $this->usage($c, 1000);
        $this->evaluate($c);
        Notification::assertSentToTimes($this->owner, UsageLimitNotification::class, 2);
    }

    public function test_blocked_fires_platform_event(): void
    {
        $this->limitTo('free', 1000);
        $c = $this->makeContainer($this->ws);
        $this->actingAs($this->platformAdmin());
        $channel = $this->postJson('/api/v1/admin/notifications/channels', ['type' => 'webhook', 'name' => 'ops', 'config' => ['url' => 'https://ops.example.test/hook']])->json('data.id');
        $this->putJson('/api/v1/admin/notifications/routes', ['routes' => ['usage.blocked' => [$channel]]])->assertOk();

        $this->usage($c, 2000);
        $this->evaluate($c);

        $this->assertSame(['usage.blocked'], DB::table('notification_deliveries')->pluck('event')->all());
    }

    public function test_thresholds_read_from_settings(): void
    {
        $this->limitTo('free', 1000);
        Settings::set(['limits.warn_percent' => 50, 'limits.block_percent' => 150], null);
        $c = $this->makeContainer($this->ws);

        $this->usage($c, 500);
        $this->assertSame('warn_80', $this->evaluate($c)->limit_state);
        $this->usage($c, 1400);
        $this->assertSame('warn_100', $this->evaluate($c)->limit_state);
        $this->usage($c, 1500);
        $this->assertSame('blocked', $this->evaluate($c)->limit_state);
    }

    public function test_blocked_publishes_route_state(): void
    {
        $this->limitTo('free', 1000);
        $c = $this->makeContainer($this->ws);

        $this->usage($c, 1500);
        $this->evaluate($c);

        $this->assertSame('blocked', app(RouteBus::class)->routes[$c->builtinHost()]['limit_state']);
    }

    public function test_container_resource_has_usage_block(): void
    {
        $this->limitTo('free', 1000);
        $c = $this->makeContainer($this->ws);
        $this->usage($c, 250);
        $this->evaluate($c);

        $this->actingAs($this->owner)->getJson("/api/v1/containers/{$c->id}")->assertOk()
            ->assertJsonPath('data.usage.requests', 250)
            ->assertJsonPath('data.usage.limit', 1000)
            ->assertJsonPath('data.usage.percent', 25)
            ->assertJsonPath('data.usage.state', 'ok')
            ->assertJsonPath('data.usage.window_ends_at', '2027-04-01T00:00:00.000000Z');
    }
}
