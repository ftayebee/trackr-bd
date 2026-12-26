<?php

namespace Tests\Feature;

use App\Enums\ContainerMoveStatus;
use App\Enums\ContainerStatus;
use App\Enums\DomainStatus;
use App\Enums\WorkspaceRole;
use App\Jobs\MoveContainerRegionJob;
use App\Jobs\ProvisionContainerJob;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\ContainerMove;
use App\Models\Domain;
use App\Models\Region;
use App\Models\User;
use App\Services\ContainerMover;
use App\Services\DomainVerifier;
use App\Services\Gateway\InMemoryRouteBus;
use App\Services\Gateway\RouteBus;
use App\Services\Runtime\ContainerProvisioner;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\FakeDocker;
use Tests\TestCase;

class ContainerRegionMoveTest extends TestCase
{
    private function bus(): InMemoryRouteBus
    {
        return app(RouteBus::class);
    }

    private function docker(int $health = 200): FakeDocker
    {
        config(['platform.provisioner' => 'docker', 'platform.docker.ready_timeout' => 5]);
        $this->app->forgetInstance(ContainerProvisioner::class);
        Sleep::fake(syncWithCarbon: true);
        Http::fake(['127.0.0.1:*/healthz' => Http::response('', $health)]);

        return FakeDocker::install();
    }

    /**
     * A paused container, with all four regions open to move between.
     *
     * @return array{0: User, 1: Container}
     */
    private function paused(string $region = 'eu', ContainerStatus $status = ContainerStatus::Paused): array
    {
        $this->activateRegions('eu', 'use', 'usw');
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace, $region, 'pro');
        $container->forceFill([
            'status' => $status, 'gtm_config' => self::CONFIG, 'gtm_container_id' => 'GTM-TEST1234',
            'geo_headers' => true, 'web_gtm_id' => 'GTM-WEB1234', 'gtm_serving_path' => '/abc', 'setup_progress' => ['meta' => true],
        ])->save();

        return [$user, $container->fresh()];
    }

    private function customDomain(Container $container, string $recordType = 'cname', string $status = 'active', string $host = 'data.shop.com'): Domain
    {
        return $container->domains()->create([
            'host' => $host, 'kind' => 'custom', 'record_type' => $recordType,
            'expected_target' => $container->region->ingress_host, 'status' => $status,
        ])->fresh();
    }

    private function move(Container $container, string $region)
    {
        return $this->postJson("/api/v1/containers/{$container->id}/region", ['region' => $region]);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function directions(): array
    {
        return ['global to regional' => ['global', 'eu'], 'regional to global' => ['eu', 'global']];
    }

    #[DataProvider('directions')]
    public function test_a_move_changes_only_the_addresses_and_stays_paused(string $from, string $to): void
    {
        $docker = $this->docker();
        [$user, $container] = $this->paused($from);
        $builtin = $container->domains()->sole();
        $this->bus()->routes["{$container->public_id}-preview.{$from}.trk.example.io"] = ['stale' => true];
        $keep = ['name', 'public_id', 'gtm_config', 'gtm_container_id', 'geo_headers', 'web_gtm_id', 'gtm_serving_path', 'setup_progress', 'runtime', 'host_port', 'status'];

        $this->actingAs($user);
        $this->move($container, $to)->assertAccepted()
            ->assertJsonPath('data.status', 'paused')->assertJsonPath('data.region.code', $to)
            ->assertJsonPath('data.move', null)->assertJsonPath('data.can_resume', true);

        $fresh = $container->fresh();
        $this->assertSame($container->only($keep), $fresh->only($keep));
        $this->assertSame("{$container->public_id}-preview.{$to}.trk.example.io", $fresh->previewHost());
        $newBuiltin = $fresh->domains()->sole();
        $this->assertSame([$builtin->id, "{$container->public_id}.{$to}.trk.example.io", "{$to}.trk.example.io", DomainStatus::Active],
            [$newBuiltin->id, $newBuiltin->host, $newBuiltin->expected_target, $newBuiltin->status]);
        $this->assertSame([$newBuiltin->host], array_keys($this->bus()->routes), 'the old built-in and preview hosts are gone');
        $this->assertSame(['paused', ''], [$this->bus()->routes[$newBuiltin->host]['state'], $this->bus()->routes[$newBuiltin->host]['upstream']]);
        $this->assertSame([], $docker->containers, 'the check runtime is removed and nothing else runs');

        $move = ContainerMove::sole();
        $this->assertSame(ContainerMoveStatus::Completed, $move->status);
        $this->assertNotNull($move->closed_at);
        $this->assertSame(['name' => 'Main site', 'from' => $from, 'to' => $to], AuditLog::where('action', 'container.region_change_started')->sole()->properties);
        $changed = AuditLog::where('action', 'container.region_changed')->sole();
        $this->assertSame(['name' => 'Main site', 'from' => $from, 'to' => $to], $changed->properties);
        $this->assertSame($user->id, $changed->actor_id);
    }

    public function test_the_check_boots_the_destination_settings_beside_the_container(): void
    {
        $docker = $this->docker();
        [$user, $container] = $this->paused();
        $during = null;
        $docker->onRun = function () use ($container, &$during) {
            $during = [$container->fresh()->status, $container->fresh()->region->code, ContainerMove::sole()->status, count($this->bus()->puts)];
        };
        $puts = count($this->bus()->puts);

        $this->actingAs($user);
        $this->move($container, 'usw')->assertAccepted();

        $run = implode(' ', $docker->commandsFor('run')[0]);
        $this->assertCount(1, $docker->commandsFor('run'));
        $this->assertStringContainsString("--name trackr-{$container->public_id}-check", $run);
        $this->assertStringContainsString("PREVIEW_SERVER_URL=https://{$container->public_id}-preview.usw.trk.example.io", $run);
        $this->assertStringContainsString('--label trackr.role=check', $run);
        $this->assertStringContainsString('--restart no', $run);
        $this->assertStringNotContainsString(self::CONFIG, $docker->allCommandText());
        $this->assertSame([ContainerStatus::Paused, 'eu', ContainerMoveStatus::Checking, $puts], $during);
        $this->assertNull($container->fresh()->host_port);
    }

    public function test_moving_then_resuming_reaches_one_runtime_at_the_new_address(): void
    {
        $docker = $this->docker();
        [$user, $container] = $this->paused('global');
        $this->actingAs($user);

        $this->move($container, 'eu')->assertAccepted();
        $this->postJson("/api/v1/containers/{$container->id}/resume")->assertOk()->assertJsonPath('data.status', 'running');

        $this->assertEqualsCanonicalizing(["trackr-{$container->public_id}", "trackr-{$container->public_id}-preview"], array_keys($docker->containers));
        $withUpstream = array_filter($this->bus()->routes, fn (array $r) => $r['role'] === 'tagging' && $r['upstream'] !== '');
        $this->assertSame(["{$container->public_id}.eu.trk.example.io"], array_keys($withUpstream));
    }

    public function test_a_domain_that_needs_new_dns_blocks_resume_until_it_is_active(): void
    {
        Notification::fake();
        [$user, $container] = $this->paused();
        $domain = $this->customDomain($container);
        $this->actingAs($user);

        $this->move($container, 'global')->assertAccepted()
            ->assertJsonPath('data.move.status', 'awaiting_dns')
            ->assertJsonPath('data.move.from', ['code' => 'eu', 'name' => 'Europe'])
            ->assertJsonPath('data.move.to', ['code' => 'global', 'name' => 'Asia'])
            ->assertJsonPath('data.move.error', null)
            ->assertJsonPath('data.move.pending_domains', [[
                'id' => $domain->id, 'host' => 'data.shop.com', 'status' => 'pending_dns',
                'record' => ['type' => 'CNAME', 'name' => 'data.shop.com', 'value' => 'global.trk.example.io'],
            ]])
            ->assertJsonPath('data.can_resume', false)->assertJsonPath('data.resume_blocked', 'dns_pending');
        $this->assertSame('global.trk.example.io', $domain->fresh()->expected_target);
        $this->assertNotNull($domain->fresh()->next_check_at);
        $this->assertArrayNotHasKey('data.shop.com', $this->bus()->routes);
        $this->postJson("/api/v1/containers/{$container->id}/resume")->assertStatus(409)
            ->assertJsonPath('error', 'dns_pending')
            ->assertJsonPath('message', 'Update the DNS record of data.shop.com first. You can resume once its DNS and HTTPS are verified.');

        $this->fakeDns(['CNAME data.shop.com' => [['CNAME', 'global.trk.example.io.']]]);
        $this->postJson("/api/v1/domains/{$domain->id}/verify")->assertOk()->assertJsonPath('data.status', 'active');

        $this->assertSame(ContainerMoveStatus::Completed, ContainerMove::sole()->status);
        $this->getJson("/api/v1/containers/{$container->id}")->assertJsonPath('data.status', 'paused')
            ->assertJsonPath('data.move', null)->assertJsonPath('data.can_resume', true);
        $this->assertSame('paused', $this->bus()->routes['data.shop.com']['state']);
        $this->postJson("/api/v1/containers/{$container->id}/resume")->assertOk()->assertJsonPath('data.status', 'running');
    }

    public function test_removing_the_last_waiting_domain_completes_the_move(): void
    {
        [$user, $container] = $this->paused();
        $first = $this->customDomain($container);
        $second = $this->customDomain($container, host: 'sst.shop.com');
        $this->actingAs($user);
        $this->move($container, 'global')->assertJsonCount(2, 'data.move.pending_domains');

        $this->deleteJson("/api/v1/domains/{$first->id}")->assertNoContent();
        $this->assertSame(ContainerMoveStatus::AwaitingDns, ContainerMove::sole()->status);
        $this->deleteJson("/api/v1/domains/{$second->id}")->assertNoContent();

        $this->assertSame(ContainerMoveStatus::Completed, ContainerMove::sole()->status);
    }

    public function test_resume_settles_a_move_whose_domains_became_active_unnoticed(): void
    {
        Queue::fake([ProvisionContainerJob::class]);
        [$user, $container] = $this->paused();
        $domain = $this->customDomain($container);
        $this->actingAs($user);
        $this->move($container, 'global')->assertAccepted();
        Domain::whereKey($domain->id)->update(['status' => DomainStatus::Active]);

        $this->postJson("/api/v1/containers/{$container->id}/resume")->assertOk()->assertJsonPath('data.move', null);

        $this->assertSame(ContainerMoveStatus::Completed, ContainerMove::sole()->status);
    }

    public function test_an_a_record_with_the_same_address_stays_active_and_completes_at_once(): void
    {
        Region::query()->update(['ipv4' => '203.0.113.10']);
        [$user, $container] = $this->paused();
        $domain = $this->customDomain($container, 'a');
        $this->actingAs($user);

        $this->move($container, 'global')->assertAccepted()->assertJsonPath('data.move', null)->assertJsonPath('data.can_resume', true)
            ->assertJsonPath('data.server_url', 'https://data.shop.com');

        $this->assertSame(DomainStatus::Active, $domain->fresh()->status);
        $this->assertSame('global.trk.example.io', $domain->fresh()->expected_target);
        $this->assertSame('paused', $this->bus()->routes['data.shop.com']['state']);
    }

    public function test_an_a_record_becomes_a_cname_where_the_destination_has_no_address(): void
    {
        Region::where('code', 'eu')->update(['ipv4' => '203.0.113.10']);
        [$user, $container] = $this->paused();
        $domain = $this->customDomain($container, 'a');
        $this->actingAs($user);

        $this->move($container, 'global')->assertAccepted()
            ->assertJsonPath('data.move.pending_domains.0.record', ['type' => 'CNAME', 'name' => 'data.shop.com', 'value' => 'global.trk.example.io']);

        $this->assertSame('cname', $domain->fresh()->record_type);
    }

    public function test_a_domain_over_the_plan_limit_stays_over_it_and_does_not_block_resume(): void
    {
        [$user, $container] = $this->paused();
        $domain = $this->customDomain($container, status: 'over_limit');
        $domain->forceFill(['status_before_limit' => 'active'])->saveQuietly();
        $this->actingAs($user);

        $this->move($container, 'global')->assertAccepted()->assertJsonPath('data.can_resume', true);

        $this->assertSame([DomainStatus::OverLimit, 'pending_dns'], [$domain->fresh()->status, $domain->fresh()->status_before_limit]);
    }

    public function test_moving_back_while_waiting_for_dns_replaces_the_move(): void
    {
        Notification::fake();
        [$user, $container] = $this->paused();
        $domain = $this->customDomain($container);
        $this->actingAs($user);
        $this->move($container, 'global')->assertAccepted();

        $this->move($container, 'eu')->assertAccepted()->assertJsonPath('data.move.to.code', 'eu')->assertJsonPath('data.move.status', 'awaiting_dns');
        $this->assertSame(1, ContainerMove::whereNull('closed_at')->count());

        $this->fakeDns(['CNAME data.shop.com' => [['CNAME', 'eu.trk.example.io.']]]);
        app(DomainVerifier::class)->verify($domain->fresh());
        $this->getJson("/api/v1/containers/{$container->id}")->assertJsonPath('data.move', null)->assertJsonPath('data.can_resume', true);
    }

    public function test_a_failed_check_changes_nothing_and_a_retry_succeeds(): void
    {
        $docker = $this->docker();
        [$user, $container] = $this->paused();
        $domain = $this->customDomain($container);
        $docker->failRunFor = ["trackr-{$container->public_id}-check"];
        $routes = $this->bus()->routes;
        $this->actingAs($user);

        $response = $this->move($container, 'global')->assertAccepted()
            ->assertJsonPath('data.move.status', 'failed')->assertJsonPath('data.move.pending_domains', [])
            ->assertJsonPath('data.region.code', 'eu')->assertJsonPath('data.can_resume', true);

        $error = $response->json('data.move.error');
        $this->assertNotEmpty($error);
        $this->assertStringNotContainsString(self::CONFIG, $error);
        $this->assertStringNotContainsString('fakeAuthValue', $error);
        $this->assertSame($container->getAttributes(), $container->fresh()->getAttributes());
        $this->assertSame($domain->getAttributes(), $domain->fresh()->getAttributes());
        $this->assertSame($routes, $this->bus()->routes);
        $this->assertSame(['name' => 'Main site', 'from' => 'eu', 'to' => 'global', 'reason' => $error], AuditLog::where('action', 'container.region_change_failed')->sole()->properties);
        $this->assertSame(0, AuditLog::where('action', 'container.region_changed')->count());

        $docker->failRunFor = [];
        $this->move($container, 'global')->assertAccepted()->assertJsonPath('data.region.code', 'global')->assertJsonPath('data.move.status', 'awaiting_dns');
        $this->assertSame(1, ContainerMove::whereNull('closed_at')->count(), 'the failed move is closed by the retry');
    }

    public function test_a_failed_second_move_still_shows_the_domains_waiting_for_dns(): void
    {
        Notification::fake();
        $docker = $this->docker();
        [$user, $container] = $this->paused();
        $domain = $this->customDomain($container);
        $this->actingAs($user);
        $this->move($container, 'global')->assertJsonPath('data.move.status', 'awaiting_dns');
        $docker->failRunFor = ["trackr-{$container->public_id}-check"];

        $this->move($container, 'usw')->assertAccepted()
            ->assertJsonPath('data.move.status', 'failed')->assertJsonPath('data.move.to.code', 'usw')
            ->assertJsonPath('data.move.pending_domains', [[
                'id' => $domain->id, 'host' => 'data.shop.com', 'status' => 'pending_dns',
                'record' => ['type' => 'CNAME', 'name' => 'data.shop.com', 'value' => 'global.trk.example.io'],
            ]])
            ->assertJsonPath('data.resume_blocked', 'dns_pending')->assertJsonPath('data.can_resume', false);

        $this->fakeDns(['CNAME data.shop.com' => [['CNAME', 'global.trk.example.io.']]]);
        $this->postJson("/api/v1/domains/{$domain->id}/verify")->assertOk()->assertJsonPath('data.status', 'active');
        $this->getJson("/api/v1/containers/{$container->id}")->assertJsonPath('data.move.pending_domains', [])
            ->assertJsonPath('data.resume_blocked', null)->assertJsonPath('data.can_resume', true);
    }

    public function test_an_unhealthy_destination_is_removed_and_reported_without_the_config(): void
    {
        $docker = $this->docker(health: 503);
        $docker->logs = 'loading gtm_auth=fakeAuthValue '.self::CONFIG;
        [$user, $container] = $this->paused();
        $this->actingAs($user);

        $error = $this->move($container, 'global')->assertAccepted()->assertJsonPath('data.move.status', 'failed')->json('data.move.error');

        $this->assertStringContainsString('did not become healthy', $error);
        $this->assertStringNotContainsString(self::CONFIG, $error);
        $this->assertStringNotContainsString('fakeAuthValue', $error);
        $this->assertSame([], $docker->containers);
    }

    public function test_a_container_that_stops_being_paused_during_the_check_is_not_switched(): void
    {
        $docker = $this->docker();
        [$user, $container] = $this->paused();
        $docker->onRun = fn (string $name) => str_ends_with($name, '-check')
            ? Container::whereKey($container->id)->update(['status' => ContainerStatus::Provisioning]) : null;
        $this->actingAs($user);

        $this->move($container, 'global')->assertAccepted()->assertJsonPath('data.region.code', 'eu');

        $this->assertSame(ContainerMoveStatus::Failed, ContainerMove::sole()->status);
        $this->assertSame("{$container->public_id}.eu.trk.example.io", $container->domains()->sole()->host);
    }

    public function test_a_destination_deactivated_after_the_request_fails_the_move(): void
    {
        Queue::fake();
        [$user, $container] = $this->paused();
        $this->actingAs($user);
        $this->move($container, 'usw')->assertAccepted()->assertJsonPath('data.move.status', 'queued')->assertJsonPath('data.resume_blocked', 'move_in_progress');
        Region::where('code', 'usw')->update(['active' => false]);

        $this->runQueuedMove();

        $this->assertSame(ContainerMoveStatus::Failed, ContainerMove::sole()->status);
        $this->assertSame('eu', $container->fresh()->region->code);
    }

    public function test_a_taken_destination_host_fails_the_move(): void
    {
        [$user, $container] = $this->paused();
        [, $other] = $this->paused();
        $other->domains()->create(['host' => "{$container->public_id}.usw.trk.example.io", 'kind' => 'custom', 'expected_target' => 'x', 'status' => 'active']);
        $this->actingAs($user);

        $this->move($container, 'usw')->assertAccepted()->assertJsonPath('data.move.status', 'failed')->assertJsonPath('data.region.code', 'eu');
    }

    public function test_a_second_request_while_moving_returns_409_and_dispatches_nothing(): void
    {
        Queue::fake();
        [$user, $container] = $this->paused();
        $this->actingAs($user);
        $this->move($container, 'usw')->assertAccepted();

        $this->move($container, 'usw')->assertStatus(409)->assertJsonPath('error', 'move_in_progress');

        Queue::assertPushed(MoveContainerRegionJob::class, 1);
        Queue::assertPushedOn('provision', MoveContainerRegionJob::class);
        $this->assertSame(1, ContainerMove::count());
    }

    public function test_a_seventh_region_request_in_a_minute_returns_429(): void
    {
        Queue::fake();
        $this->freezeSecond();
        [$user, $container] = $this->paused();
        $this->actingAs($user);
        $this->getJson("/api/v1/containers/{$container->id}/requests"); // another throttled route has its own count

        for ($i = 0; $i < 6; $i++) {
            $this->move($container, 'mars')->assertUnprocessable();
        }
        $this->move($container, 'usw')->assertTooManyRequests();

        $this->assertSame(0, ContainerMove::count());
    }

    public function test_a_container_that_is_not_paused_returns_409(): void
    {
        Queue::fake();
        foreach ([ContainerStatus::Running, ContainerStatus::Disabled, ContainerStatus::AwaitingConfig] as $status) {
            [$user, $container] = $this->paused();
            $container->forceFill(['status' => $status])->saveQuietly();
            $this->actingAs($user);

            $this->move($container, 'usw')->assertStatus(409)->assertJsonPath('error', 'not_paused');
        }

        Queue::assertNotPushed(MoveContainerRegionJob::class);
        $this->assertSame(0, ContainerMove::count());
    }

    /** @return array<string, array{0: mixed}> */
    public static function refusedRegions(): array
    {
        return ['current' => ['eu'], 'inactive' => ['usw'], 'unknown' => ['mars'], 'missing' => [null], 'not text' => [['use']]];
    }

    #[DataProvider('refusedRegions')]
    public function test_a_region_the_container_cannot_move_to_is_rejected(mixed $region): void
    {
        Queue::fake();
        [$user, $container] = $this->paused();
        Region::where('code', 'usw')->update(['active' => false]);

        $this->actingAs($user)->postJson("/api/v1/containers/{$container->id}/region", ['region' => $region])
            ->assertUnprocessable()->assertJsonValidationErrors('region');

        Queue::assertNotPushed(MoveContainerRegionJob::class);
        $this->assertSame(0, ContainerMove::count());
    }

    public function test_a_stuck_move_can_be_retried_and_its_late_job_does_nothing(): void
    {
        Queue::fake();
        $this->freezeSecond();
        [$user, $container] = $this->paused();
        $this->actingAs($user);
        $this->move($container, 'usw')->assertAccepted();
        $stuck = ContainerMove::sole();
        $this->travel(15)->minutes();

        $this->move($container, 'use')->assertAccepted()->assertJsonPath('data.move.to.code', 'use')->assertJsonPath('data.move.status', 'queued');
        (new MoveContainerRegionJob($stuck))->handle(app(ContainerMover::class));

        $this->assertSame('eu', $container->fresh()->region->code);
        $this->assertSame(ContainerMoveStatus::Failed, $stuck->fresh()->status);
        $this->assertNotNull($stuck->fresh()->closed_at);
        $this->assertSame(1, AuditLog::where('action', 'container.region_change_failed')->count());
    }

    public function test_a_job_that_starts_after_15_minutes_fails_its_move(): void
    {
        Queue::fake();
        $this->freezeSecond();
        [$user, $container] = $this->paused();
        $this->actingAs($user);
        $this->move($container, 'usw')->assertAccepted();
        $this->travel(15)->minutes();

        $this->runQueuedMove();

        $this->assertSame(ContainerMoveStatus::Failed, ContainerMove::sole()->status);
        $this->assertSame('eu', $container->fresh()->region->code);
    }

    public function test_a_crashed_job_marks_the_move_failed_but_never_a_finished_one(): void
    {
        Queue::fake();
        [$user, $container] = $this->paused();
        $this->actingAs($user);
        $this->move($container, 'usw')->assertAccepted();
        $move = ContainerMove::sole();

        (new MoveContainerRegionJob($move))->failed(new RuntimeException('killed near '.self::CONFIG));

        $this->assertSame(ContainerMoveStatus::Failed, $move->fresh()->status);
        $this->assertStringNotContainsString(self::CONFIG, $move->fresh()->error);

        $move->forceFill(['status' => ContainerMoveStatus::Completed, 'closed_at' => now(), 'error' => null])->save();
        (new MoveContainerRegionJob($move))->failed(new RuntimeException('late'));
        $this->assertSame(ContainerMoveStatus::Completed, $move->fresh()->status);
    }

    public function test_reconcile_leaves_a_check_in_flight_alone_and_removes_a_leftover_one(): void
    {
        $docker = $this->docker();
        [, $moving] = $this->paused();
        [, $idle] = $this->paused();
        ContainerMove::factory()->for($moving)->status(ContainerMoveStatus::Checking)->create();
        foreach ([$moving, $idle] as $c) {
            $docker->containers["trackr-{$c->public_id}-check"] = ['running' => true, 'port' => 1, 'restarts' => 0, 'container' => $c->public_id, 'oom' => false, 'role' => 'check'];
        }

        $this->artisan('containers:reconcile')->assertSuccessful();
        $this->artisan('containers:redeploy-all')->assertSuccessful();

        $this->assertSame(["trackr-{$moving->public_id}-check"], array_keys($docker->containers));
        $this->assertSame(ContainerStatus::Paused, $moving->fresh()->status);
    }

    public function test_dns_seen_for_the_old_region_during_a_switch_is_ignored(): void
    {
        [, $container] = $this->paused();
        $domain = $this->customDomain($container, status: 'pending_dns')->load('container.region');
        $global = Region::where('code', 'global')->first();
        Http::fake(function (Request $request) use ($container, $global) {
            Container::whereKey($container->id)->update(['region_id' => $global->id]);

            return Http::response(['Status' => 0, 'Answer' => str_contains($request->url(), 'type=CNAME')
                ? [['name' => 'data.shop.com.', 'type' => 5, 'TTL' => 300, 'data' => 'eu.trk.example.io.']] : []]);
        });

        app(DomainVerifier::class)->verify($domain);

        $this->assertSame(DomainStatus::PendingDns, $domain->fresh()->status);
    }

    public function test_region_options_show_the_new_host_and_each_dns_change(): void
    {
        Region::whereIn('code', ['eu', 'global'])->update(['ipv4' => '203.0.113.10']);
        [$user, $container] = $this->paused();
        Region::where('code', 'usw')->update(['active' => false]);
        $cname = $this->customDomain($container);
        $a = $this->customDomain($container, 'a', host: 'sst.shop.com');

        $response = $this->actingAs($user)->getJson("/api/v1/containers/{$container->id}/region-options")->assertOk();

        $this->assertSame(['global', 'use'], array_column($response->json('data'), 'code'));
        $this->assertSame([
            'code' => 'global', 'name' => 'Asia', 'location' => 'Asia', 'active' => true,
            'builtin_host' => "{$container->public_id}.global.trk.example.io",
            'domains' => [
                ['id' => $cname->id, 'host' => 'data.shop.com', 'dns_change' => true, 'record' => ['type' => 'CNAME', 'name' => 'data.shop.com', 'value' => 'global.trk.example.io']],
                ['id' => $a->id, 'host' => 'sst.shop.com', 'dns_change' => false, 'record' => ['type' => 'A', 'name' => 'sst.shop.com', 'value' => '203.0.113.10']],
            ],
        ], $response->json('data.0'));
        $this->assertTrue($response->json('data.1.domains.1.dns_change'));
        $this->assertSame('CNAME', $response->json('data.1.domains.1.record.type'));
    }

    /** @return array<string, array{0: WorkspaceRole, 1: bool}> */
    public static function roles(): array
    {
        return [
            'owner' => [WorkspaceRole::Owner, true],
            'admin' => [WorkspaceRole::Admin, true],
            'developer' => [WorkspaceRole::Developer, true],
            'billing' => [WorkspaceRole::Billing, false],
            'viewer' => [WorkspaceRole::Viewer, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_only_infrastructure_roles_can_change_region(WorkspaceRole $role, bool $allowed): void
    {
        Queue::fake();
        [, $container] = $this->paused();
        $member = User::factory()->create();
        $container->workspace->addMember($member, $role);
        $this->actingAs($member);

        $this->getJson("/api/v1/containers/{$container->id}/region-options")->assertStatus($allowed ? 200 : 403);
        $this->move($container, 'usw')->assertStatus($allowed ? 202 : 403);

        $this->assertSame($allowed ? 1 : 0, ContainerMove::count());
    }

    public function test_outsiders_guests_and_suspended_workspaces_are_refused(): void
    {
        Queue::fake();
        [$user, $container] = $this->paused();
        [$outsider] = $this->userWithWorkspace('Grace Hopper');
        $options = "/api/v1/containers/{$container->id}/region-options";

        $this->getJson($options)->assertUnauthorized();
        $this->move($container, 'usw')->assertUnauthorized();
        $this->actingAs($outsider);
        $this->getJson($options)->assertForbidden();
        $this->move($container, 'usw')->assertForbidden();
        $container->workspace->forceFill(['suspended_at' => now(), 'suspended_reason' => 'x'])->save();
        $this->actingAs($user);
        $this->move($container, 'usw')->assertForbidden()->assertJsonPath('error', 'workspace_suspended');

        $this->assertSame(0, ContainerMove::count());
    }

    private function runQueuedMove(): void
    {
        Queue::pushed(MoveContainerRegionJob::class)->sole()->handle(app(ContainerMover::class));
    }
}
