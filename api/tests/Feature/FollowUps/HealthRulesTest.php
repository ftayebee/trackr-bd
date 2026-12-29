<?php

namespace Tests\Feature\FollowUps;

use App\Models\Container;
use App\Models\Domain;
use App\Models\User;
use App\Notifications\FollowUpMail;
use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRunner;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Rules\DataStopped;
use App\Services\FollowUps\Rules\DomainDisconnected;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\SpySms;
use Tests\TestCase;

class HealthRulesTest extends TestCase
{
    /** @return list<Due> */
    private function due(string $rule): array
    {
        return [...app($rule)->due(now())];
    }

    /** @return array{User, Container} a running container that has received requests */
    private function liveContainer(string $name = 'Ada Lovelace'): array
    {
        [$user, $workspace] = $this->userWithWorkspace($name);
        $container = $this->makeContainer($workspace, 'eu');
        $this->set($container, ['name' => 'Shop', 'status' => 'running', 'first_request_at' => now()->subMonth()]);

        return [$user, $container->fresh()];
    }

    private function set(Container $container, array $attributes): void
    {
        DB::table('containers')->where('id', $container->id)->update($attributes);
    }

    private function customDomain(Container $container, ?CarbonInterface $failingSince = null, string $host = 'sst.shop.com'): Domain
    {
        $domain = $container->domains()->create([
            'host' => $host, 'kind' => 'custom', 'record_type' => 'cname',
            'expected_target' => 'eu.trk.example.io', 'status' => 'active', 'verified_at' => now(),
        ]);
        $domain->forceFill(['failing_since' => $failingSince, 'health_failed_at' => $failingSince])->saveQuietly();

        return $domain->fresh();
    }

    /** Requests in the hour that started $hoursAgo full hours before the current one. */
    private function traffic(Container $container, int $hoursAgo, int $requests): CarbonInterface
    {
        $hour = now()->utc()->startOfHour()->subHours($hoursAgo);
        DB::table('usage_hourly')->insert(['container_id' => $container->id, 'hour' => $hour, 'requests' => $requests]);

        return $hour->copy()->addHour();
    }

    /** Requests from another customer in every hour around now: proof that our own counting works. */
    private function otherCustomersHaveTraffic(): void
    {
        [, $other] = $this->liveContainer('Barbara Liskov');
        $first = now()->utc()->startOfHour()->subHours(300);
        $rows = [];
        for ($i = 0; $i < 600; $i++) {
            $rows[] = ['container_id' => $other->id, 'hour' => $first->copy()->addHours($i), 'requests' => 10];
        }
        DB::table('usage_hourly')->insert($rows);
    }

    public function test_the_health_rules_are_registered(): void
    {
        $this->assertContains(DomainDisconnected::class, FollowUpRunner::RULES);
        $this->assertContains(DataStopped::class, FollowUpRunner::RULES);
    }

    public function test_a_failing_domain_alerts_its_owner_by_email_and_sms_even_when_unsubscribed(): void
    {
        Notification::fake();
        Settings::set(['followups.enabled' => true, 'followups.test_mode' => false], $this->platformAdmin());
        [$user, $container] = $this->liveContainer();
        $user->forceFill([
            'unsubscribed_at' => now(), 'locale' => 'en',
            'phone' => '+8801712345678', 'phone_verified_at' => now(), 'sms_opt_in_at' => now(),
        ])->save();
        $since = now()->subHour();
        $domain = $this->customDomain($container, $since);

        [$due] = $this->due(DomainDisconnected::class);
        $this->assertTrue($due->user->is($user));
        $this->assertSame(['domain_disconnected', "domain:{$domain->id}:{$since->format('Ymd')}", ['email', 'sms'], true], [$due->key, $due->scope, $due->channels, $due->urgent]);
        $this->assertSame(['host' => 'sst.shop.com', 'container' => 'Shop', 'url' => Links::app("/containers/{$container->id}")], $due->params);

        $sms = new SpySms;
        $rows = (new FollowUpRunner($sms, [app(DomainDisconnected::class)]))->run();

        $this->assertSame(['sent', 'sent'], array_column($rows, 'outcome'));
        Notification::assertSentTo($user, FollowUpMail::class, fn (FollowUpMail $mail) => $mail->key === 'domain_disconnected');
        $this->assertStringContainsString('sst.shop.com is disconnected', $sms->sent[0]['message']);
    }

    public function test_a_domain_that_is_fine_or_long_broken_does_not_alert(): void
    {
        [, $container] = $this->liveContainer();
        $domain = $this->customDomain($container);
        $this->assertSame([], $this->due(DomainDisconnected::class));

        // Failed once: not yet an outage.
        $domain->forceFill(['health_failed_at' => now()])->saveQuietly();
        $this->assertSame([], $this->due(DomainDisconnected::class));

        // Broken since before follow-ups were switched on.
        $domain->forceFill(['failing_since' => now()->subDays(5)])->saveQuietly();
        $this->assertSame([], $this->due(DomainDisconnected::class));
    }

    public function test_a_second_outage_of_the_same_domain_alerts_again(): void
    {
        [, $container] = $this->liveContainer();
        $domain = $this->customDomain($container, now()->subHour());
        [$first] = $this->due(DomainDisconnected::class);

        $this->travel(10)->days();
        $domain->forceFill(['failing_since' => now()->subHour()])->saveQuietly();
        [$second] = $this->due(DomainDisconnected::class);

        $this->assertNotSame($first->scope, $second->scope);
    }

    public function test_a_domain_that_keeps_dropping_alerts_once_a_day(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(12));
        [, $container] = $this->liveContainer();
        $domain = $this->customDomain($container, now()->subHours(6));
        [$first] = $this->due(DomainDisconnected::class);

        // Came back, then dropped again the same day.
        $domain->forceFill(['failing_since' => now()->subHour()])->saveQuietly();
        [$again] = $this->due(DomainDisconnected::class);

        $this->assertSame($first->scope, $again->scope);
    }

    public function test_a_suspended_workspace_gets_no_domain_alert(): void
    {
        [, $container] = $this->liveContainer();
        $this->customDomain($container, now()->subHour());
        $container->workspace->forceFill(['suspended_at' => now()])->save();

        $this->assertSame([], $this->due(DomainDisconnected::class));
    }

    public function test_data_stopped_fires_after_48_quiet_hours(): void
    {
        $this->otherCustomersHaveTraffic();
        [$user, $container] = $this->liveContainer();
        $last = $this->traffic($container, 49, 500);

        // 47 hours and a bit since the last busy hour ended.
        $this->travelTo($last->copy()->addHours(47));
        $this->assertSame([], $this->due(DataStopped::class));

        $this->travelTo($last->copy()->addHours(48)->addMinutes(5));
        [$due] = $this->due(DataStopped::class);
        $this->assertTrue($due->user->is($user));
        $this->assertSame(['data_stopped', "container:{$container->id}:{$last->timestamp}", ['email', 'sms'], false], [$due->key, $due->scope, $due->channels, $due->urgent]);
        $this->assertSame(['container' => 'Shop', 'url' => Links::app("/containers/{$container->id}")], $due->params);

        // Quiet for a week: too late to be news.
        $this->travelTo($last->copy()->addDays(7));
        $this->assertSame([], $this->due(DataStopped::class));
    }

    public function test_a_trickle_of_traffic_is_not_an_outage(): void
    {
        $this->otherCustomersHaveTraffic();
        [, $container] = $this->liveContainer();
        $this->traffic($container, 80, 30);
        $last = $this->traffic($container, 49, 19);
        $this->traffic($container, 49 + 8 * 24, 5000);

        $this->travelTo($last->copy()->addHours(49));

        $this->assertSame([], $this->due(DataStopped::class));
    }

    public function test_fifty_requests_in_the_week_before_are_enough(): void
    {
        $this->otherCustomersHaveTraffic();
        [, $container] = $this->liveContainer();
        $this->traffic($container, 80, 30);
        $last = $this->traffic($container, 49, 20);

        $this->travelTo($last->copy()->addHours(49));

        $this->assertCount(1, $this->due(DataStopped::class));
    }

    public function test_data_stopped_stays_quiet_when_the_reason_is_known(): void
    {
        $this->otherCustomersHaveTraffic();
        [, $paused] = $this->liveContainer();
        [, $blocked] = $this->liveContainer('Grace Hopper');
        [, $suspended] = $this->liveContainer('Alan Turing');
        [, $disconnected] = $this->liveContainer('Edsger Dijkstra');
        [, $unrouted] = $this->liveContainer('Ken Thompson');
        $this->customDomain($unrouted, null, 'sst.unrouted.com')->forceFill(['status' => 'over_limit'])->saveQuietly();
        foreach ([$paused, $blocked, $suspended, $disconnected, $unrouted] as $container) {
            $last = $this->traffic($container, 49, 500);
        }
        $this->set($paused, ['status' => 'paused']);
        $this->set($blocked, ['limit_state' => 'blocked']);
        $suspended->workspace->forceFill(['suspended_at' => now()])->save();
        $this->customDomain($disconnected, now()->subDays(2), 'sst.disconnected.com');

        $this->travelTo($last->copy()->addHours(49));

        $this->assertSame([], $this->due(DataStopped::class));
    }

    public function test_data_stopped_stays_quiet_when_our_own_counting_was_down(): void
    {
        // Nobody on the platform has a counted request: the gateway or the rollup is down, not the customer's site.
        [, $container] = $this->liveContainer();
        $last = $this->traffic($container, 49, 500);

        $this->travelTo($last->copy()->addHours(49));

        $this->assertSame([], $this->due(DataStopped::class));
    }

    public function test_traffic_coming_back_then_stopping_again_alerts_again(): void
    {
        $this->otherCustomersHaveTraffic();
        [, $container] = $this->liveContainer();
        $last = $this->traffic($container, 49, 500);
        $this->travelTo($last->copy()->addHours(49));
        [$first] = $this->due(DataStopped::class);

        $back = $this->traffic($container, 0, 500);
        $this->assertSame([], $this->due(DataStopped::class));

        $this->travelTo($back->copy()->addHours(49));
        [$second] = $this->due(DataStopped::class);

        $this->assertNotSame($first->scope, $second->scope);
    }
}
