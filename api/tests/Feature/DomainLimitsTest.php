<?php

namespace Tests\Feature;

use App\Enums\DomainStatus;
use App\Models\Container;
use App\Models\Domain;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\DomainLimitNotification;
use App\Services\Billing\SubscriptionMapper;
use App\Services\DomainLimits;
use App\Services\Gateway\GatewayRoutes;
use App\Services\Gateway\RouteBus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DomainLimitsTest extends TestCase
{
    private User $owner;

    private Workspace $ws;

    private Container $container;

    /** @var list<Domain> oldest first */
    private array $domains = [];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2027-03-15 12:00:00', 'UTC'));
        [$this->owner, $this->ws] = $this->userWithWorkspace();
        Plan::where('code', 'business')->update(['domain_limit' => 5]);
        Plan::where('code', 'pro')->update(['domain_limit' => 2]);
        $this->container = $this->makeContainer($this->ws, 'eu', 'business');
        foreach (['a', 'b', 'c', 'd'] as $i => $sub) {
            $this->domains[] = $this->container->domains()->create([
                'host' => "{$sub}.shop.example", 'kind' => 'custom', 'record_type' => 'CNAME',
                'expected_target' => 'eu.trk.localhost', 'status' => 'active', 'created_at' => now()->subDays(10 - $i),
            ]);
        }
    }

    private function downgradeTo(string $plan): void
    {
        $this->container->forceFill(['plan_id' => Plan::where('code', $plan)->value('id')])->save();
        app(DomainLimits::class)->check($this->container->fresh());
    }

    private function statuses(): array
    {
        return $this->container->domains()->where('kind', 'custom')->orderBy('created_at')->pluck('status', 'host')
            ->map(fn ($s) => $s instanceof DomainStatus ? $s->value : $s)->all();
    }

    public function test_downgrade_starts_14_day_grace_and_notifies(): void
    {
        $this->downgradeTo('pro');

        $c = $this->container->fresh();
        $this->assertSame('2027-03-29 12:00:00', $c->domains_grace_until->toDateTimeString());
        $this->assertSame(['a.shop.example' => 'active', 'b.shop.example' => 'active', 'c.shop.example' => 'active', 'd.shop.example' => 'active'], $this->statuses());
        Notification::assertSentTo($this->owner, DomainLimitNotification::class, fn ($n) => $n->kind === 'started');

        // A second check during grace does not restart it or notify again.
        $this->travel(1)->days();
        app(DomainLimits::class)->check($c);
        $this->assertSame('2027-03-29 12:00:00', $c->fresh()->domains_grace_until->toDateTimeString());
        Notification::assertSentToTimes($this->owner, DomainLimitNotification::class, 1);
    }

    public function test_after_grace_oldest_kept_others_over_limit_and_unrouted(): void
    {
        $this->downgradeTo('pro');
        $bus = app(RouteBus::class);
        $this->assertArrayHasKey('d.shop.example', $bus->routes);

        $this->travel(14)->days();
        $this->artisan('domains:enforce-limits')->assertSuccessful();

        $this->assertSame(['a.shop.example' => 'active', 'b.shop.example' => 'active', 'c.shop.example' => 'over_limit', 'd.shop.example' => 'over_limit'], $this->statuses());
        $this->assertArrayNotHasKey('c.shop.example', $bus->routes);
        $this->assertArrayNotHasKey('d.shop.example', $bus->routes);
        $this->assertArrayHasKey('a.shop.example', $bus->routes);
        $over = Domain::where('host', 'c.shop.example')->first();
        $this->assertNotNull($over->over_limit_since);
        $this->assertSame('Your Pro plan includes 2 custom domains.', $over->status_reason);
        Notification::assertSentTo($this->owner, DomainLimitNotification::class, fn ($n) => $n->kind === 'ended');
    }

    public function test_upgrade_restores_over_limit_domains(): void
    {
        $this->downgradeTo('pro');
        $this->travel(15)->days();
        app(DomainLimits::class)->check($this->container->fresh());

        $this->downgradeTo('business');

        $this->assertSame(['a.shop.example' => 'active', 'b.shop.example' => 'active', 'c.shop.example' => 'active', 'd.shop.example' => 'active'], $this->statuses());
        $this->assertNull($this->container->fresh()->domains_grace_until);
        $this->assertNull(Domain::where('host', 'd.shop.example')->value('over_limit_since'));
        $this->assertArrayHasKey('d.shop.example', app(RouteBus::class)->routes);
    }

    public function test_restore_returns_unverified_domain_to_its_previous_state(): void
    {
        $this->domains[3]->forceFill(['status' => 'pending_dns'])->save();
        $this->downgradeTo('pro');
        $this->travel(15)->days();
        app(DomainLimits::class)->check($this->container->fresh());
        $this->assertSame('over_limit', $this->statuses()['d.shop.example']);

        $this->downgradeTo('business');

        $this->assertSame('pending_dns', $this->statuses()['d.shop.example']);
    }

    public function test_removing_domains_restores_within_limit(): void
    {
        $this->downgradeTo('pro');
        $this->travel(15)->days();
        app(DomainLimits::class)->check($this->container->fresh());

        $this->actingAs($this->owner)->deleteJson('/api/v1/domains/'.$this->domains[0]->id)->assertNoContent();
        $this->actingAs($this->owner)->deleteJson('/api/v1/domains/'.$this->domains[1]->id)->assertNoContent();

        $this->assertSame(['c.shop.example' => 'active', 'd.shop.example' => 'active'], $this->statuses());
        $this->assertNull($this->container->fresh()->domains_grace_until);
    }

    public function test_reminder_sent_3_days_before(): void
    {
        $this->downgradeTo('pro');

        $this->travelTo(CarbonImmutable::parse('2027-03-26 11:30:00', 'UTC'));
        $this->artisan('domains:enforce-limits')->assertSuccessful();
        Notification::assertNotSentTo($this->owner, DomainLimitNotification::class, fn ($n) => $n->kind === 'reminder');

        $this->travelTo(CarbonImmutable::parse('2027-03-26 12:30:00', 'UTC'));
        $this->artisan('domains:enforce-limits')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2027-03-26 13:30:00', 'UTC'));
        $this->artisan('domains:enforce-limits')->assertSuccessful();

        Notification::assertSentToTimes($this->owner, DomainLimitNotification::class, 2); // started + one reminder
        Notification::assertSentTo($this->owner, DomainLimitNotification::class, fn ($n) => $n->kind === 'reminder');
    }

    public function test_over_limit_not_routable(): void
    {
        $d = $this->domains[0];
        $d->status = DomainStatus::OverLimit;

        $this->assertFalse(GatewayRoutes::routable($d));
        $this->assertFalse(DomainStatus::OverLimit->isChecking());
    }

    public function test_canceled_subscription_starts_domain_grace(): void
    {
        // The mapper's plan-change hook runs the domain check (Free allows 1 domain).
        $this->container->workspace->forceFill(['plan_id' => Plan::default()->id])->save();
        $this->container->forceFill(['plan_id' => Plan::default()->id])->save();
        foreach (SubscriptionMapper::$planChanged as $hook) {
            $hook($this->container->workspace->fresh());
        }

        $this->assertNotNull($this->container->fresh()->domains_grace_until);
    }
}
