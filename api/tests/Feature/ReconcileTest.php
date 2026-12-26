<?php

namespace Tests\Feature;

use App\Enums\ContainerStatus;
use App\Jobs\DeprovisionContainerJob;
use App\Jobs\ProvisionContainerJob;
use App\Models\Container;
use App\Services\Gateway\GatewayRoutes;
use App\Services\Gateway\InMemoryRouteBus;
use App\Services\Gateway\RouteBus;
use App\Services\Runtime\ContainerProvisioner;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeDocker;
use Tests\TestCase;

class ReconcileTest extends TestCase
{
    private FakeDocker $docker;

    protected function setUp(): void
    {
        parent::setUp();
        config(['platform.provisioner' => 'docker']);
        $this->app->forgetInstance(ContainerProvisioner::class);
        $this->docker = FakeDocker::install();
    }

    private function bus(): InMemoryRouteBus
    {
        return app(RouteBus::class);
    }

    private function container(ContainerStatus $status, ?int $port = 49153): Container
    {
        [, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $container->forceFill([
            'gtm_config' => self::CONFIG, 'gtm_container_id' => 'GTM-TEST1234',
            'status' => $status, 'runtime' => $port ? ['port' => $port, 'image' => 'img'] : null,
        ])->save();

        return $container->fresh();
    }

    private function dockerHas(Container $c, bool $running, int $port = 49153): void
    {
        $this->docker->containers["trackr-{$c->public_id}"] = ['running' => $running, 'port' => $port, 'restarts' => 0, 'container' => $c->public_id, 'oom' => false];
    }

    public function test_running_container_missing_in_docker_becomes_error(): void
    {
        $c = $this->container(ContainerStatus::Running);

        $this->artisan('containers:reconcile')->assertSuccessful();

        $this->assertSame(ContainerStatus::Error, $c->fresh()->status);
        $this->assertSame('Runtime stopped unexpectedly.', $c->fresh()->status_reason);
        $this->assertSame('error', $this->bus()->routes[$c->builtinHost()]['state']);
    }

    public function test_running_container_exited_in_docker_becomes_error(): void
    {
        $c = $this->container(ContainerStatus::Running);
        $this->dockerHas($c, running: false);

        $this->artisan('containers:reconcile')->assertSuccessful();

        $this->assertSame(ContainerStatus::Error, $c->fresh()->status);
    }

    public function test_error_container_running_again_and_healthy_becomes_running(): void
    {
        Http::fake(['127.0.0.1:49153/healthz' => Http::response('ok')]);
        $c = $this->container(ContainerStatus::Error);
        $c->forceFill(['status_reason' => 'Runtime stopped unexpectedly.'])->save();
        $this->dockerHas($c, running: true);

        $this->artisan('containers:reconcile')->assertSuccessful();

        $this->assertSame(ContainerStatus::Running, $c->fresh()->status);
        $this->assertNull($c->fresh()->status_reason);
        $this->assertSame('127.0.0.1:49153', $this->bus()->routes[$c->builtinHost()]['upstream']);
    }

    public function test_recovery_keeps_the_preview_server(): void
    {
        Http::fake(['127.0.0.1:49153/healthz' => Http::response('ok')]);
        $c = $this->container(ContainerStatus::Error);
        $c->forceFill(['runtime' => ['port' => 49153, 'image' => 'img', 'preview_port' => 59153]])->save();
        $this->dockerHas($c, running: true);

        $this->artisan('containers:reconcile')->assertSuccessful();

        $this->assertSame(ContainerStatus::Running, $c->fresh()->status);
        $this->assertSame(59153, $c->fresh()->runtime['preview_port']);
        $this->assertArrayHasKey($c->fresh()->previewHost(), $this->bus()->routes);
    }

    public function test_preview_repair_is_scheduled(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode("\n");

        $this->assertStringContainsString('containers:ensure-preview', $commands);
    }

    public function test_error_container_running_but_unhealthy_stays_error(): void
    {
        Http::fake(['127.0.0.1:49153/healthz' => Http::response('', 503)]);
        $c = $this->container(ContainerStatus::Error);
        $this->dockerHas($c, running: true);

        $this->artisan('containers:reconcile')->assertSuccessful();

        $this->assertSame(ContainerStatus::Error, $c->fresh()->status);
    }

    public function test_changed_port_updates_runtime_and_route(): void
    {
        $c = $this->container(ContainerStatus::Running, port: 49153);
        $this->dockerHas($c, running: true, port: 50001);

        $this->artisan('containers:reconcile')->assertSuccessful();

        $this->assertSame(50001, $c->fresh()->runtime['port']);
        $this->assertSame('127.0.0.1:50001', $this->bus()->routes[$c->builtinHost()]['upstream']);
    }

    public function test_provisioning_containers_are_left_alone(): void
    {
        $c = $this->container(ContainerStatus::Provisioning, port: null);

        $this->artisan('containers:reconcile')->assertSuccessful();

        $this->assertSame(ContainerStatus::Provisioning, $c->fresh()->status);
    }

    public function test_reconcile_rebuilds_the_map_only_when_redis_lost_it(): void
    {
        $c = $this->container(ContainerStatus::Running);
        $this->dockerHas($c, running: true);
        $this->bus()->routes['recent.example'] = ['state' => 'running'];

        $this->artisan('containers:reconcile')->assertSuccessful();
        $this->assertArrayHasKey('recent.example', $this->bus()->routes, 'no full rewrite while the map exists: it could undo a concurrent publish');

        $this->bus()->reset();
        $this->bus()->initialized = false;
        $this->artisan('containers:reconcile')->assertSuccessful();
        $this->assertArrayHasKey($c->builtinHost(), $this->bus()->routes);
    }

    public function test_reconcile_does_not_override_a_status_changed_meanwhile(): void
    {
        Http::fake(['127.0.0.1:49153/healthz' => Http::response('ok')]);
        $c = $this->container(ContainerStatus::Error);
        $this->dockerHas($c, running: true);
        $this->docker->onPort = fn () => Container::whereKey($c->id)->first()->update(['status' => ContainerStatus::Paused]);

        $this->artisan('containers:reconcile')->assertSuccessful();

        $this->assertSame(ContainerStatus::Paused, $c->fresh()->status);
    }

    public function test_orphaned_runtimes_are_removed(): void
    {
        $deleted = $this->container(ContainerStatus::Running);
        $this->dockerHas($deleted, running: true);
        $deleted->delete();
        $paused = $this->container(ContainerStatus::Paused, port: null);
        $this->dockerHas($paused, running: true, port: 49154);
        $provisioning = $this->container(ContainerStatus::Provisioning, port: null);
        $this->dockerHas($provisioning, running: true, port: 49155);
        $this->docker->containers['trackr-ghost123'] = ['running' => true, 'port' => 49156, 'restarts' => 0, 'container' => 'ghost123', 'oom' => false];

        $this->artisan('containers:reconcile')->assertSuccessful();

        $this->assertArrayNotHasKey("trackr-{$deleted->public_id}", $this->docker->containers);
        $this->assertArrayNotHasKey("trackr-{$paused->public_id}", $this->docker->containers);
        $this->assertArrayNotHasKey('trackr-ghost123', $this->docker->containers);
        $this->assertArrayHasKey("trackr-{$provisioning->public_id}", $this->docker->containers, 'a deploy in flight is not an orphan');
    }

    public function test_orphaned_preview_servers_are_removed(): void
    {
        $this->docker->containers['trackr-ghost456-preview'] = ['running' => true, 'port' => 59156, 'restarts' => 0, 'container' => 'ghost456', 'oom' => false, 'role' => 'preview'];

        $this->artisan('containers:reconcile')->assertSuccessful();

        $this->assertArrayNotHasKey('trackr-ghost456-preview', $this->docker->containers);
    }

    public function test_reconcile_survives_docker_being_down(): void
    {
        $c = $this->container(ContainerStatus::Running);
        $this->docker->daemonDown = true;

        $this->artisan('containers:reconcile')->assertFailed();

        $this->assertSame(ContainerStatus::Running, $c->fresh()->status, 'no verdicts while Docker itself is unreachable');
    }

    public function test_pausing_deprovisions_and_publishes_paused(): void
    {
        $c = $this->container(ContainerStatus::Running);
        $this->dockerHas($c, running: true);

        $c->update(['status' => ContainerStatus::Paused]);

        $this->assertArrayNotHasKey("trackr-{$c->public_id}", $this->docker->containers);
        $this->assertSame('paused', $this->bus()->routes[$c->builtinHost()]['state']);
        $this->assertNull($c->fresh()->runtime);
    }

    public function test_disabling_publishes_disabled(): void
    {
        $c = $this->container(ContainerStatus::Running);

        $c->update(['status' => ContainerStatus::Disabled]);

        $this->assertSame('disabled', $this->bus()->routes[$c->builtinHost()]['state']);
    }

    public function test_resuming_from_paused_dispatches_provision(): void
    {
        $c = $this->container(ContainerStatus::Paused, port: null);
        Queue::fake();

        $c->update(['status' => ContainerStatus::Running]);

        Queue::assertPushed(ProvisionContainerJob::class, fn ($j) => $j->containerId === $c->id);
    }

    public function test_provisioner_status_changes_do_not_trigger_the_observer(): void
    {
        $c = $this->container(ContainerStatus::Provisioning, port: null);
        Queue::fake();

        $c->update(['status' => ContainerStatus::Running]);
        $c->update(['status' => ContainerStatus::Error]);

        Queue::assertNothingPushed();
    }

    public function test_limit_state_change_republishes(): void
    {
        $c = $this->container(ContainerStatus::Running);

        $c->update(['limit_state' => 'blocked']);

        $this->assertSame('blocked', $this->bus()->routes[$c->builtinHost()]['limit_state']);
    }

    public function test_destroy_dispatches_deprovision_with_hosts(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $c = $this->makeContainer($workspace);
        $c->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => 'active']);
        Queue::fake();

        $this->actingAs($user)->deleteJson("/api/v1/containers/{$c->id}")->assertNoContent();

        Queue::assertPushed(DeprovisionContainerJob::class, fn ($j) => $j->publicId === $c->public_id
            && collect($j->hosts)->sort()->values()->all() === collect([$c->builtinHost(), 'data.shop.com', $c->previewHost()])->sort()->values()->all());
    }

    public function test_deprovision_job_removes_runtime_and_routes(): void
    {
        $c = $this->container(ContainerStatus::Running);
        $this->dockerHas($c, running: true);
        $this->assertArrayHasKey($c->builtinHost(), $this->bus()->routes);
        $c->delete();

        (new DeprovisionContainerJob($c->public_id, [$c->builtinHost()]))->handle(app(ContainerProvisioner::class), app(GatewayRoutes::class));

        $this->assertArrayNotHasKey("trackr-{$c->public_id}", $this->docker->containers);
        $this->assertArrayNotHasKey($c->builtinHost(), $this->bus()->routes);
    }

    public function test_redeploy_all_dispatches_for_containers_with_config_only(): void
    {
        $with = $this->container(ContainerStatus::Running);
        $paused = $this->container(ContainerStatus::Paused, port: null);
        [, $ws] = $this->userWithWorkspace('No Config');
        $without = $this->makeContainer($ws);
        Queue::fake();

        $this->artisan('containers:redeploy-all')->assertSuccessful();

        Queue::assertPushed(ProvisionContainerJob::class, 1);
        Queue::assertPushed(ProvisionContainerJob::class, fn ($j) => $j->containerId === $with->id);
    }
}
