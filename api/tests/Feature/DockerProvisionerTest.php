<?php

namespace Tests\Feature;

use App\Enums\ContainerStatus;
use App\Http\Resources\ContainerResource;
use App\Jobs\ProvisionContainerJob;
use App\Models\Container;
use App\Models\Region;
use App\Services\Gateway\InMemoryRouteBus;
use App\Services\Gateway\RouteBus;
use App\Services\Runtime\ContainerProvisioner;
use App\Services\Runtime\DockerProvisioner;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use LogicException;
use RuntimeException;
use Tests\Support\FakeDocker;
use Tests\TestCase;

class DockerProvisionerTest extends TestCase
{
    private FakeDocker $docker;

    private const IMAGE = 'gcr.io/cloud-tagging-10302018/gtm-cloud-image@sha256:59ef3fa649e2aebf831e354d42454cf80700a445bd9199acc3fcdd0a30fa3749';

    protected function setUp(): void
    {
        parent::setUp();
        config(['platform.provisioner' => 'docker', 'platform.docker.ready_timeout' => 5]);
        $this->app->forgetInstance(ContainerProvisioner::class);
        $this->docker = FakeDocker::install();
        Sleep::fake(syncWithCarbon: true);
    }

    private function bus(): InMemoryRouteBus
    {
        return app(RouteBus::class);
    }

    private function containerWithConfig(): Container
    {
        [, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $container->forceFill(['gtm_config' => self::CONFIG, 'gtm_container_id' => 'GTM-TEST1234', 'status' => ContainerStatus::Provisioning])->save();

        return $container->fresh();
    }

    private function healthy(): void
    {
        Http::fake(['127.0.0.1:*/healthz' => Http::response('ok')]);
    }

    private function provision(Container $container): Container
    {
        (new ProvisionContainerJob($container))->handle(app(ContainerProvisioner::class));

        return $container->fresh();
    }

    public function test_provision_runs_tagging_with_env_file_and_limits(): void
    {
        $this->healthy();
        $container = $this->containerWithConfig();

        $this->provision($container);

        $run = $this->docker->commandsFor('run')[0];
        $text = implode(' ', $run);
        foreach ([
            "--name trackr-{$container->public_id}",
            '--network trackr',
            '--env-file',
            '--memory 256m',
            '--cpus 0.25',
            '--restart unless-stopped',
            '-p 127.0.0.1:20000:8080',
            '-e PORT=8080',
            "-e PREVIEW_SERVER_URL=https://{$container->public_id}-preview.eu.trk.example.io",
            "--label trackr.container={$container->public_id}",
            '--label trackr.role=tagging',
        ] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        $this->assertSame(self::IMAGE, end($run));
        $this->assertStringNotContainsString(self::CONFIG, $this->docker->allCommandText(), 'config must never be a process argument');
        $this->assertStringNotContainsString('fakeAuthValue', $this->docker->allCommandText());
    }

    public function test_provision_starts_a_preview_server_beside_the_tagging_server(): void
    {
        $this->healthy();
        $container = $this->provision($this->containerWithConfig());

        $runs = $this->docker->commandsFor('run');
        $this->assertCount(2, $runs);
        $preview = implode(' ', $runs[1]);
        foreach ([
            "--name trackr-{$container->public_id}-preview",
            '--network trackr',
            '--env-file',
            '--memory 256m',
            '--cpus 0.25',
            '--restart unless-stopped',
            '-e RUN_AS_PREVIEW_SERVER=true',
            '-p 127.0.0.1:30000:8080',
            "--label trackr.container={$container->public_id}",
            '--label trackr.role=preview',
        ] as $part) {
            $this->assertStringContainsString($part, $preview);
        }
        $this->assertStringNotContainsString('PREVIEW_SERVER_URL', $preview);
        $this->assertSame('CONTAINER_CONFIG='.self::CONFIG."\n", $this->docker->envFileContents);
        $this->assertSame(ContainerStatus::Running, $container->status);
        $this->assertSame(30000, $container->runtime['preview_port']);
        $this->assertArrayNotHasKey('preview_error', $container->runtime);
    }

    public function test_preview_failure_keeps_the_container_running(): void
    {
        $this->healthy();
        $container = $this->containerWithConfig();
        $this->docker->failRunFor = ["trackr-{$container->public_id}-preview"];

        $container = $this->provision($container);

        $this->assertSame(ContainerStatus::Running, $container->status);
        $this->assertNull($container->status_reason);
        $this->assertSame(20000, $container->runtime['port']);
        $this->assertArrayNotHasKey('preview_port', $container->runtime);
        $this->assertNotEmpty($container->runtime['preview_error']);
        $this->assertStringNotContainsString(self::CONFIG, $container->runtime['preview_error']);
    }

    public function test_the_container_is_running_before_the_preview_starts(): void
    {
        $this->healthy();
        $container = $this->containerWithConfig();
        $statusWhenPreviewStarted = null;
        $this->docker->onRun = function (string $name) use ($container, &$statusWhenPreviewStarted) {
            if (str_ends_with($name, '-preview')) {
                $statusWhenPreviewStarted = $container->fresh()->status;
            }
        };

        $container = $this->provision($container);

        $this->assertSame(ContainerStatus::Running, $statusWhenPreviewStarted, 'a slow preview must not hold the container in provisioning');
        $this->assertSame(30000, $container->runtime['preview_port']);
        $this->assertSame(20000, $container->runtime['port']);
    }

    public function test_a_failed_reprovision_removes_the_old_preview(): void
    {
        Http::fake(['127.0.0.1:*/healthz' => Http::response('', 503)]);
        $container = $this->containerWithConfig();
        // The old preview server from the previous deploy is still running.
        $this->docker->containers["trackr-{$container->public_id}-preview"] = ['running' => true, 'port' => 30000, 'restarts' => 0, 'container' => $container->public_id, 'role' => 'preview', 'oom' => false];
        $this->docker->crashAfterRun = true; // the new tagging server crash-loops

        $container = $this->provision($container);

        $this->assertSame(ContainerStatus::Error, $container->status);

        $removed = array_map(fn ($c) => $c[3] ?? null, $this->docker->commandsFor('rm'));
        $this->assertContains("trackr-{$container->public_id}-preview", $removed);
    }

    public function test_ensure_preview_command_restarts_a_preview_that_stopped(): void
    {
        $this->healthy();
        $container = $this->provision($this->containerWithConfig());
        unset($this->docker->containers["trackr-{$container->public_id}-preview"]);
        $this->docker->commands = [];

        $this->artisan('containers:ensure-preview')->assertSuccessful();

        $names = array_map(fn ($c) => $c[array_search('--name', $c, true) + 1], $this->docker->commandsFor('run'));
        $this->assertSame(["trackr-{$container->public_id}-preview"], $names);
    }

    public function test_the_container_api_shows_a_preview_failure(): void
    {
        $this->healthy();
        $container = $this->containerWithConfig();
        $this->docker->failRunFor = ["trackr-{$container->public_id}-preview"];
        $container = $this->provision($container);

        $data = (new ContainerResource($container))->resolve();

        $this->assertNotEmpty($data['preview_error']);
        $this->assertStringNotContainsString(self::CONFIG, $data['preview_error']);
    }

    public function test_deprovision_removes_both_containers(): void
    {
        $this->healthy();
        $container = $this->provision($this->containerWithConfig());

        app(ContainerProvisioner::class)->deprovision($container->public_id);

        $removed = array_map(fn ($c) => $c[3] ?? null, $this->docker->commandsFor('rm'));
        $this->assertContains("trackr-{$container->public_id}", $removed);
        $this->assertContains("trackr-{$container->public_id}-preview", $removed);
    }

    public function test_ensure_preview_starts_only_the_preview(): void
    {
        $this->healthy();
        $container = $this->provision($this->containerWithConfig());
        $container->forceFill(['runtime' => ['port' => 20000, 'image' => self::IMAGE]])->save();
        $this->docker->commands = [];

        app(ContainerProvisioner::class)->ensurePreview($container->fresh());

        $runs = $this->docker->commandsFor('run');
        $this->assertCount(1, $runs);
        $this->assertStringContainsString("--name trackr-{$container->public_id}-preview", implode(' ', $runs[0]));
        $fresh = $container->fresh();
        $this->assertSame(ContainerStatus::Running, $fresh->status);
        $this->assertSame(30000, $fresh->runtime['preview_port']);
        $this->assertSame(20000, $fresh->runtime['port']);
    }

    public function test_ensure_preview_command_covers_running_containers_only(): void
    {
        $this->healthy();
        $running = $this->provision($this->containerWithConfig());
        $running->forceFill(['runtime' => ['port' => 20000, 'image' => self::IMAGE]])->save();
        [, $ws] = $this->userWithWorkspace();
        $paused = $this->makeContainer($ws);
        $paused->forceFill(['status' => ContainerStatus::Paused, 'gtm_config' => self::CONFIG])->save();
        $this->docker->commands = [];

        $this->artisan('containers:ensure-preview')->assertSuccessful();

        $names = array_map(fn ($c) => $c[array_search('--name', $c, true) + 1], $this->docker->commandsFor('run'));
        $this->assertSame(["trackr-{$running->public_id}-preview"], $names);
        $this->assertSame(30000, $running->fresh()->runtime['preview_port']);
        $this->assertArrayHasKey("{$running->public_id}-preview.eu.trk.example.io", $this->bus()->routes);
    }

    public function test_plan_limits_and_local_overrides(): void
    {
        $this->healthy();
        $container = $this->containerWithConfig();
        config(['platform.docker.resource_overrides' => ['memory' => '512m']]);

        $this->provision($container);

        $text = implode(' ', $this->docker->commandsFor('run')[0]);
        $this->assertStringContainsString('--memory 512m', $text);
        $this->assertStringContainsString('--cpus 0.25', $text);
    }

    public function test_env_file_contains_config_and_is_deleted(): void
    {
        $this->healthy();
        $this->provision($this->containerWithConfig());

        $this->assertSame('CONTAINER_CONFIG='.self::CONFIG."\n", $this->docker->envFileContents);
        $this->assertFileDoesNotExist($this->docker->envFilePath);
    }

    public function test_healthy_container_becomes_running_with_port_and_route(): void
    {
        $this->healthy();
        $container = $this->provision($this->containerWithConfig());

        $this->assertSame(ContainerStatus::Running, $container->status);
        $this->assertNull($container->status_reason);
        $this->assertSame(20000, $container->runtime['port']);
        $this->assertSame(20000, $container->host_port);
        $this->assertSame(self::IMAGE, $container->runtime['image']);
        $this->assertNotNull($container->provisioned_at);
        $route = $this->bus()->routes[$container->builtinHost()];
        $this->assertSame('running', $route['state']);
        $this->assertSame('127.0.0.1:20000', $route['upstream']);
    }

    public function test_network_reach_checks_health_and_routes_by_container_name(): void
    {
        // On a server whose host firewall drops bridge-to-host traffic, only the
        // container's own name on the runtime network is reachable from the API and gateway.
        config(['platform.docker.reach' => 'network']);
        Http::fake([
            '127.0.0.1:*' => Http::response('blocked', 503),
            'trackr-*:8080/healthz' => Http::response('ok'),
        ]);

        $container = $this->provision($this->containerWithConfig());

        $this->assertSame(ContainerStatus::Running, $container->status);
        $this->assertSame(20000, $container->runtime['port'], 'the port is still published for local tools');
        $this->assertSame("trackr-{$container->public_id}:8080", $this->bus()->routes[$container->builtinHost()]['upstream']);
        Http::assertSent(fn ($request) => $request->url() === "http://trackr-{$container->public_id}:8080/healthz");
    }

    /** @return array{0: Container, 1: Region} a paused container and the region to check it in, on a network-reach server */
    private function pausedOnNetworkReach(): array
    {
        config(['platform.docker.reach' => 'network']);
        $container = $this->containerWithConfig();
        $container->forceFill(['status' => ContainerStatus::Paused])->saveQuietly();

        return [$container->fresh(), Region::where('code', 'usw')->first()];
    }

    private function assertCheckLeftNothing(Container $container): void
    {
        $this->assertSame([], $this->docker->containers, 'the check runtime is removed');
        $this->assertSame($container->getAttributes(), $container->fresh()->getAttributes());
        $this->assertSame([], $this->bus()->routes);
    }

    public function test_region_check_on_network_reach_uses_its_own_name_and_publishes_no_port(): void
    {
        [$container, $region] = $this->pausedOnNetworkReach();
        $this->bus()->reset();
        Http::fake(["trackr-{$container->public_id}-check:8080/healthz" => Http::response('ok')]);

        $this->assertNull(app(ContainerProvisioner::class)->checkDestination($container, $region));

        $run = $this->docker->commandsFor('run')[0];
        $this->assertContains("trackr-{$container->public_id}-check", $run);
        $this->assertNotContains('-p', $run);
        $this->assertContains("PREVIEW_SERVER_URL=https://{$container->public_id}-preview.usw.trk.example.io", $run);
        Http::assertSent(fn ($request) => $request->url() === "http://trackr-{$container->public_id}-check:8080/healthz");
        $this->assertCheckLeftNothing($container);
    }

    public function test_failed_region_check_on_network_reach_is_removed(): void
    {
        [$container, $region] = $this->pausedOnNetworkReach();
        $this->bus()->reset();
        Http::fake(["trackr-{$container->public_id}-check:8080/healthz" => Http::response('', 503)]);
        $this->docker->crashAfterRun = true;

        $this->assertSame('The tagging server exited while starting.', app(ContainerProvisioner::class)->checkDestination($container, $region));

        $this->assertCheckLeftNothing($container);
    }

    public function test_region_check_that_throws_on_network_reach_is_removed(): void
    {
        [$container, $region] = $this->pausedOnNetworkReach();
        $this->bus()->reset();
        Http::fake(fn () => throw new LogicException('unexpected'));

        try {
            app(ContainerProvisioner::class)->checkDestination($container, $region);
            $this->fail('The exception should reach the job.');
        } catch (LogicException) {
            $this->assertCount(1, $this->docker->commandsFor('run'));
        }

        $this->assertCheckLeftNothing($container);
    }

    public function test_unready_container_becomes_error_with_scrubbed_logs_and_is_removed(): void
    {
        Http::fake(['127.0.0.1:*/healthz' => Http::response('', 503)]);
        $this->docker->logs = "Starting server\nFetching config gtm_auth=fakeAuthValue&gtm_preview=env-1 from ".self::CONFIG."\nstill waiting on upstream";
        $container = $this->provision($this->containerWithConfig());

        $this->assertSame(ContainerStatus::Error, $container->status);
        $this->assertStringContainsString('did not become healthy within 5 seconds', $container->status_reason);
        $this->assertStringNotContainsString(self::CONFIG, $container->status_reason);
        $this->assertStringNotContainsString('fakeAuthValue', $container->status_reason);
        $this->assertNull($container->runtime);
        $this->assertContains(['docker', 'rm', '-f', "trackr-{$container->public_id}"], $this->docker->commands);
        $this->assertSame('error', $this->bus()->routes[$container->builtinHost()]['state']);
    }

    public function test_google_404_is_explained_and_fails_fast(): void
    {
        Http::fake(['127.0.0.1:*/healthz' => fn () => throw new ConnectionException('refused')]);
        $this->docker->crashAfterRun = true;
        $this->docker->logs = 'Qa [HttpNotFoundError]: Fetching container from https://www.googletagmanager.com/server.js?id=GTM-TEST1234&gtm_preview=env-1&gtm_auth=fakeAuthValue failed: Received HTTP status code 404.';
        $start = now();

        $container = $this->provision($this->containerWithConfig());

        $this->assertSame(ContainerStatus::Error, $container->status);
        $this->assertSame("Google could not find this container config (HTTP 404). Copy it again from the server container's settings in GTM.", $container->status_reason);
        $this->assertLessThan(5, $start->diffInSeconds(now()), 'a crash-looping container should fail without waiting for the full timeout');
    }

    public function test_docker_unavailable_sets_clear_error(): void
    {
        $this->docker->daemonDown = true;
        $container = $this->provision($this->containerWithConfig());

        $this->assertSame(ContainerStatus::Error, $container->status);
        $this->assertSame('Docker is not reachable on this machine.', $container->status_reason);
    }

    public function test_deleted_before_the_job_runs_cleans_up_and_publishes_nothing(): void
    {
        $this->healthy();
        $container = $this->containerWithConfig();
        $job = new ProvisionContainerJob($container);
        $this->docker->containers["trackr-{$container->public_id}"] = ['running' => true, 'port' => 1, 'restarts' => 0, 'container' => $container->public_id, 'oom' => false];
        $container->delete();
        $this->bus()->reset();

        $job->handle(app(ContainerProvisioner::class));

        $this->assertEmpty($this->docker->commandsFor('run'));
        $this->assertContains(['docker', 'rm', '-f', "trackr-{$container->public_id}"], $this->docker->commands);
        $this->assertEmpty($this->bus()->routes);
    }

    public function test_deleted_during_provisioning_is_torn_down(): void
    {
        $this->healthy();
        $container = $this->containerWithConfig();
        $this->docker->onRun = fn () => Container::whereKey($container->id)->first()->delete();

        $this->provision($container);

        $this->assertArrayNotHasKey("trackr-{$container->public_id}", $this->docker->containers);
        $runningPuts = array_filter($this->bus()->puts, fn ($p) => $p[1]['state'] === 'running');
        $this->assertSame([], $runningPuts, 'a deleted container must never be published as running');
        $this->assertNull(Container::withTrashed()->find($container->id)->runtime);
    }

    public function test_paused_during_provisioning_stays_paused_and_is_torn_down(): void
    {
        $this->healthy();
        $container = $this->containerWithConfig();
        $this->docker->onRun = fn () => Container::whereKey($container->id)->first()->update(['status' => ContainerStatus::Paused]);

        $container = $this->provision($container);

        $this->assertSame(ContainerStatus::Paused, $container->status);
        $this->assertArrayNotHasKey("trackr-{$container->public_id}", $this->docker->containers);
        $this->assertSame('paused', $this->bus()->routes[$container->builtinHost()]['state']);
    }

    public function test_job_for_a_paused_container_does_nothing(): void
    {
        Queue::fake();
        $container = $this->containerWithConfig();
        $container->forceFill(['status' => ContainerStatus::Paused])->saveQuietly();

        $container = $this->provision($container);

        $this->assertSame(ContainerStatus::Paused, $container->status);
        $this->assertEmpty($this->docker->commandsFor('run'));
        Queue::assertNothingPushed();
    }

    public function test_each_container_gets_its_own_fixed_port(): void
    {
        $this->healthy();
        $a = $this->provision($this->containerWithConfig());
        $b = $this->provision($this->containerWithConfig());
        $again = $this->provision($a);

        $this->assertSame(20000, $a->host_port);
        $this->assertSame(20001, $b->host_port);
        $this->assertSame(20000, $again->runtime['port'], 'a redeploy keeps the same port');
    }

    public function test_port_held_by_another_program_moves_to_the_next(): void
    {
        $this->healthy();
        $this->docker->takenPorts = [20000];

        $container = $this->provision($this->containerWithConfig());

        $this->assertSame(ContainerStatus::Running, $container->status);
        $this->assertSame(20001, $container->host_port);
        $this->assertSame(20001, $container->runtime['port']);
    }

    public function test_stale_env_files_are_swept(): void
    {
        $this->healthy();
        $dir = config('platform.docker.env_dir');
        File::ensureDirectoryExists($dir);
        file_put_contents($old = $dir.'/leftover.env', 'CONTAINER_CONFIG=secret');
        touch($old, time() - 3600);

        $this->provision($this->containerWithConfig());

        $this->assertFileDoesNotExist($old);
    }

    public function test_config_changed_during_provision_redispatches(): void
    {
        $this->healthy();
        Queue::fake();
        $container = $this->containerWithConfig();
        $this->docker->onRun = fn () => Container::whereKey($container->id)->first()
            ->forceFill(['gtm_config' => base64_encode('id=GTM-OTHER99&env=1&auth=x')])->save();

        $this->provision($container);

        Queue::assertPushed(ProvisionContainerJob::class, fn ($job) => $job->containerId === $container->id);
    }

    public function test_failed_does_not_overwrite_existing_reason(): void
    {
        $container = $this->containerWithConfig();
        $container->forceFill(['status' => ContainerStatus::Error, 'status_reason' => 'Docker is not reachable on this machine.'])->save();

        (new ProvisionContainerJob($container))->failed(new RuntimeException('boom'));
        $this->assertSame('Docker is not reachable on this machine.', $container->fresh()->status_reason);

        $other = $this->containerWithConfig();
        (new ProvisionContainerJob($other))->failed(new RuntimeException('boom'));
        $this->assertSame(ContainerStatus::Error, $other->fresh()->status);
        $this->assertStringStartsWith('Provisioning failed', $other->fresh()->status_reason);
    }

    public function test_failed_scrubs_the_config_from_the_reason(): void
    {
        $container = $this->containerWithConfig();

        (new ProvisionContainerJob($container))->failed(new RuntimeException('docker: poorly formatted env file near '.self::CONFIG.' fakeAuthValue'));

        $reason = $container->fresh()->status_reason;
        $this->assertStringNotContainsString(self::CONFIG, $reason);
        $this->assertStringNotContainsString('fakeAuthValue', $reason);
    }

    public function test_scrub_handles_url_safe_configs(): void
    {
        $urlSafe = rtrim(strtr(base64_encode('id=GTM-TEST1234&env=1&auth=a?b>c~secretvalue'), '+/', '-_'), '=');

        $out = DockerProvisioner::scrub('auth value a?b>c~secretvalue leaked', $urlSafe);

        $this->assertStringNotContainsString('secretvalue', $out);
    }

    public function test_scrub_removes_raw_and_decoded_config_values(): void
    {
        $out = DockerProvisioner::scrub('a '.self::CONFIG.' b gtm_auth=fakeAuthValue&gtm_preview=env-1 c fakeAuthValue', self::CONFIG);

        $this->assertStringNotContainsString(self::CONFIG, $out);
        $this->assertStringNotContainsString('fakeAuthValue', $out);
        $this->assertStringNotContainsString('env-1', $out);
    }
}
