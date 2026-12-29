<?php

namespace Tests\Feature;

use App\Enums\ContainerMoveStatus;
use App\Enums\ContainerStatus;
use App\Enums\WorkspaceRole;
use App\Jobs\DeprovisionContainerJob;
use App\Jobs\ProvisionContainerJob;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\ContainerMove;
use App\Models\Plan;
use App\Models\Region;
use App\Models\User;
use App\Services\Gateway\GatewayRoutes;
use App\Services\Gateway\InMemoryRouteBus;
use App\Services\Gateway\RouteBus;
use App\Services\Runtime\ContainerProvisioner;
use App\Services\Runtime\SimulatedProvisioner;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\FakeDocker;
use Tests\TestCase;

class ContainerLifecycleTest extends TestCase
{
    private function bus(): InMemoryRouteBus
    {
        return app(RouteBus::class);
    }

    private function docker(): FakeDocker
    {
        config(['platform.provisioner' => 'docker', 'platform.docker.ready_timeout' => 5]);
        $this->app->forgetInstance(ContainerProvisioner::class);
        Sleep::fake(syncWithCarbon: true);
        Http::fake(['127.0.0.1:*/healthz' => Http::response('ok')]);

        return FakeDocker::install();
    }

    /** @return array{0: User, 1: Container} */
    private function container(ContainerStatus $status, bool $config = true): array
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $container->forceFill([
            'status' => $status,
            'gtm_config' => $config ? self::CONFIG : null,
            'gtm_container_id' => $config ? 'GTM-TEST1234' : null,
        ])->saveQuietly();

        return [$user, $container->fresh()];
    }

    private function url(Container $container, string $action): string
    {
        return "/api/v1/containers/{$container->id}/{$action}";
    }

    public function test_pause_then_resume_ends_with_one_runtime_and_one_upstream(): void
    {
        $docker = $this->docker();
        [$user, $container] = $this->container(ContainerStatus::Provisioning);
        ProvisionContainerJob::dispatch($container);
        $this->assertSame(ContainerStatus::Running, $container->fresh()->status);
        $this->actingAs($user);

        $this->postJson($this->url($container, 'pause'))->assertOk()
            ->assertJsonPath('data.status', 'paused')->assertJsonPath('data.can_resume', true)->assertJsonPath('data.resume_blocked', null);
        $this->assertSame([], $docker->containers);
        $this->assertSame(['paused', ''], [$this->bus()->routes[$container->builtinHost()]['state'], $this->bus()->routes[$container->builtinHost()]['upstream']]);
        $this->assertArrayNotHasKey($container->previewHost(), $this->bus()->routes);

        $docker->commands = [];
        $this->postJson($this->url($container, 'resume'))->assertOk()
            ->assertJsonPath('data.status', 'running')->assertJsonPath('data.can_resume', false);

        $tagging = array_filter($docker->containers, fn (array $c) => $c['role'] === 'tagging');
        $this->assertSame(["trackr-{$container->public_id}"], array_keys($tagging));
        $this->assertCount(2, $docker->commandsFor('run'), 'one tagging server and its preview server');
        $withUpstream = array_filter($this->bus()->routes, fn (array $r) => $r['role'] === 'tagging' && $r['upstream'] !== '');
        $this->assertSame([$container->builtinHost()], array_keys($withUpstream));
        foreach (['container.paused', 'container.resumed'] as $action) {
            $log = AuditLog::where('action', $action)->sole();
            $this->assertSame([$user->id, ['name' => 'Main site']], [$log->actor_id, $log->properties]);
        }
    }

    public function test_pause_and_resume_answer_with_the_active_custom_domain_as_server_url(): void
    {
        [$user, $container] = $this->container(ContainerStatus::Running);
        $container->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => 'active']);
        $this->actingAs($user);

        foreach (['pause', 'resume'] as $action) {
            $this->postJson($this->url($container, $action))->assertOk()->assertJsonPath('data.server_url', 'https://data.shop.com');
        }
    }

    public function test_an_unverified_member_cannot_resume_a_free_container(): void
    {
        Queue::fake();
        Settings::put('signup.require_verification', true);
        [$user, $container] = $this->container(ContainerStatus::Paused);
        $user->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($user);

        $this->postJson($this->url($container, 'resume'))->assertForbidden()->assertJsonPath('code', 'email_unverified')
            ->assertJsonPath('message', 'Pay for your plan, or verify your email address, to put this container live.');
        $this->assertSame(ContainerStatus::Paused, $container->fresh()->status);

        $container->forceFill(['plan_id' => Plan::where('code', 'pro')->value('id')])->saveQuietly();
        $this->postJson($this->url($container, 'resume'))->assertOk()->assertJsonPath('data.status', 'provisioning');
    }

    /** Change the container's row right after the next time it is read, like a request that commits in between. */
    private function changeAfterNextRead(Container $container, ContainerStatus $status): void
    {
        $done = false;
        Container::retrieved(function (Container $read) use ($container, $status, &$done) {
            if (! $done && $read->is($container)) {
                $done = true;
                Container::whereKey($container->id)->toBase()->update(['status' => $status->value]);
            }
        });
    }

    public function test_saving_a_config_does_not_overwrite_a_pause_that_came_in_between(): void
    {
        Queue::fake();
        [$user, $container] = $this->container(ContainerStatus::Running, config: false);
        $this->actingAs($user);
        $this->changeAfterNextRead($container, ContainerStatus::Paused);

        $this->putJson($this->url($container, 'config'), ['gtm_config' => self::CONFIG])->assertOk()
            ->assertJsonPath('data.status', 'paused')->assertJsonPath('data.gtm_container_id', 'GTM-TEST1234');

        $this->assertSame([ContainerStatus::Paused, self::CONFIG], [$container->fresh()->status, $container->fresh()->gtm_config]);
        $this->assertSame(['gtm_container_id' => 'GTM-TEST1234'], AuditLog::where('action', 'container.config_updated')->sole()->properties);
        Queue::assertNothingPushed();
    }

    public function test_saving_a_config_does_not_overwrite_a_disable_that_came_in_between(): void
    {
        Queue::fake();
        [$user, $container] = $this->container(ContainerStatus::Running, config: false);
        $this->actingAs($user);
        $this->changeAfterNextRead($container, ContainerStatus::Disabled);

        $this->putJson($this->url($container, 'config'), ['gtm_config' => self::CONFIG])->assertStatus(409);

        $this->assertSame([ContainerStatus::Disabled, null], [$container->fresh()->status, $container->fresh()->gtm_config]);
        Queue::assertNothingPushed();
    }

    public function test_a_deploy_failure_does_not_overwrite_a_pause_that_came_in_between(): void
    {
        Queue::fake();
        [, $container] = $this->container(ContainerStatus::Provisioning);
        $job = new ProvisionContainerJob($container);
        $this->changeAfterNextRead($container, ContainerStatus::Paused);

        $job->failed(new RuntimeException('timed out'));

        $this->assertSame([ContainerStatus::Paused, null], [$container->fresh()->status, $container->fresh()->status_reason]);
        Queue::assertNothingPushed();
    }

    /** @return array<string, array{0: ContainerStatus}> */
    public static function pausable(): array
    {
        return ['running' => [ContainerStatus::Running], 'provisioning' => [ContainerStatus::Provisioning], 'error' => [ContainerStatus::Error]];
    }

    #[DataProvider('pausable')]
    public function test_pausing_twice_removes_the_runtime_once(ContainerStatus $status): void
    {
        Queue::fake();
        [$user, $container] = $this->container($status);
        $container->forceFill(['status_reason' => 'Runtime stopped unexpectedly.'])->saveQuietly();
        $this->actingAs($user);

        $this->postJson($this->url($container, 'pause'))->assertOk()->assertJsonPath('data.status_reason', null);
        $this->postJson($this->url($container, 'pause'))->assertOk()->assertJsonPath('data.status', 'paused');

        Queue::assertPushed(DeprovisionContainerJob::class, 1);
        $this->assertSame(1, AuditLog::where('action', 'container.paused')->count());
    }

    public function test_resuming_twice_provisions_once(): void
    {
        Queue::fake();
        [$user, $container] = $this->container(ContainerStatus::Paused);
        $this->actingAs($user);

        $this->postJson($this->url($container, 'resume'))->assertOk()->assertJsonPath('data.status', 'provisioning');
        $this->postJson($this->url($container, 'resume'))->assertOk()->assertJsonPath('data.status', 'provisioning');

        Queue::assertPushed(ProvisionContainerJob::class, 1);
        $this->assertSame(1, AuditLog::where('action', 'container.resumed')->count());
    }

    public function test_resuming_without_a_config_waits_for_one_and_publishes_it(): void
    {
        Queue::fake();
        [$user, $container] = $this->container(ContainerStatus::Paused, config: false);

        $this->actingAs($user)->postJson($this->url($container, 'resume'))->assertOk()->assertJsonPath('data.status', 'awaiting_config');

        Queue::assertNothingPushed();
        $this->assertSame('awaiting_config', $this->bus()->routes[$container->builtinHost()]['state']);
    }

    /** @return array<string, array{0: string, 1: ContainerStatus}> */
    public static function refusedTransitions(): array
    {
        return [
            'pause awaiting_config' => ['pause', ContainerStatus::AwaitingConfig],
            'pause disabled' => ['pause', ContainerStatus::Disabled],
            'resume awaiting_config' => ['resume', ContainerStatus::AwaitingConfig],
            'resume disabled' => ['resume', ContainerStatus::Disabled],
            'resume error' => ['resume', ContainerStatus::Error],
        ];
    }

    #[DataProvider('refusedTransitions')]
    public function test_other_transitions_return_409(string $action, ContainerStatus $status): void
    {
        Queue::fake();
        [$user, $container] = $this->container($status);

        $this->actingAs($user)->postJson($this->url($container, $action))->assertStatus(409)
            ->assertJsonPath('error', 'invalid_transition')
            ->assertJsonPath('message', "This can't be done while the container is ".str_replace('_', ' ', $status->value).'.');

        $this->assertSame($status, $container->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_resume_is_blocked_while_a_move_is_in_flight(): void
    {
        Queue::fake();
        [$user, $container] = $this->container(ContainerStatus::Paused);
        ContainerMove::factory()->for($container)->status(ContainerMoveStatus::Checking)->create();
        $this->actingAs($user);

        $this->getJson("/api/v1/containers/{$container->id}")->assertJsonPath('data.can_resume', false)
            ->assertJsonPath('data.resume_blocked', 'move_in_progress')->assertJsonPath('data.move.status', 'checking');
        $this->postJson($this->url($container, 'resume'))->assertStatus(409)->assertJsonPath('error', 'move_in_progress');

        $this->assertSame(ContainerStatus::Paused, $container->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_resume_closes_a_failed_move(): void
    {
        Queue::fake();
        [$user, $container] = $this->container(ContainerStatus::Paused);
        $move = ContainerMove::factory()->for($container)->failed('Docker is not reachable on this machine.')->create();
        $this->actingAs($user);
        $this->getJson("/api/v1/containers/{$container->id}")->assertJsonPath('data.can_resume', true)
            ->assertJsonPath('data.move.error', 'Docker is not reachable on this machine.');

        $this->postJson($this->url($container, 'resume'))->assertOk()->assertJsonPath('data.move', null);

        $this->assertNotNull($move->fresh()->closed_at);
        $this->assertSame(ContainerMoveStatus::Failed, $move->fresh()->status);
    }

    public function test_a_move_stuck_for_15_minutes_counts_as_failed_and_no_longer_blocks_resume(): void
    {
        Queue::fake();
        $this->freezeSecond();
        [$user, $container] = $this->container(ContainerStatus::Paused);
        $move = ContainerMove::factory()->for($container)->status(ContainerMoveStatus::Queued)->create();
        $this->actingAs($user);

        $this->travel(14)->minutes();
        $this->postJson($this->url($container, 'resume'))->assertStatus(409);
        $this->travel(1)->minutes();
        $this->getJson("/api/v1/containers/{$container->id}")->assertJsonPath('data.move.status', 'failed')
            ->assertJsonPath('data.resume_blocked', null)->assertJsonPath('data.can_resume', true);
        $this->postJson($this->url($container, 'resume'))->assertOk()->assertJsonPath('data.move', null);

        $this->assertSame(ContainerMoveStatus::Failed, $move->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'container.region_change_failed')->count());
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
    public function test_only_infrastructure_roles_can_pause_and_resume(WorkspaceRole $role, bool $allowed): void
    {
        Queue::fake();
        [, $container] = $this->container(ContainerStatus::Running);
        $member = User::factory()->create();
        $container->workspace->addMember($member, $role);
        $this->actingAs($member);

        $this->postJson($this->url($container, 'pause'))->assertStatus($allowed ? 200 : 403);
        $this->assertSame($allowed ? ContainerStatus::Paused : ContainerStatus::Running, $container->fresh()->status);

        $container->forceFill(['status' => ContainerStatus::Paused])->saveQuietly();
        $this->postJson($this->url($container, 'resume'))->assertStatus($allowed ? 200 : 403);
        $this->assertSame($allowed ? ContainerStatus::Provisioning : ContainerStatus::Paused, $container->fresh()->status);
    }

    public function test_outsiders_guests_and_suspended_workspaces_are_refused(): void
    {
        Queue::fake();
        [$user, $container] = $this->container(ContainerStatus::Running);
        [$outsider] = $this->userWithWorkspace('Grace Hopper');

        foreach (['pause', 'resume'] as $action) {
            $this->postJson($this->url($container, $action))->assertUnauthorized();
        }
        foreach (['pause', 'resume'] as $action) {
            $this->actingAs($outsider)->postJson($this->url($container, $action))->assertForbidden();
        }
        $container->workspace->forceFill(['suspended_at' => now(), 'suspended_reason' => 'x'])->save();
        foreach (['pause', 'resume'] as $action) {
            $this->actingAs($user)->postJson($this->url($container, $action))->assertForbidden()->assertJsonPath('error', 'workspace_suspended');
        }

        $this->assertSame(ContainerStatus::Running, $container->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_a_late_deprovision_job_removes_nothing_after_a_resume(): void
    {
        $docker = $this->docker();
        [, $container] = $this->container(ContainerStatus::Provisioning);
        ProvisionContainerJob::dispatch($container);
        $running = array_keys($docker->containers);
        $this->assertNotEmpty($running);

        (new DeprovisionContainerJob($container->public_id))->handle(app(ContainerProvisioner::class), app(GatewayRoutes::class));

        $this->assertSame($running, array_keys($docker->containers));
        $this->assertSame('running', $this->bus()->routes[$container->builtinHost()]['state']);
    }

    public function test_the_simulated_provisioner_does_not_start_a_paused_container(): void
    {
        [, $container] = $this->container(ContainerStatus::Provisioning);
        Container::whereKey($container->id)->update(['status' => ContainerStatus::Paused]);

        app(SimulatedProvisioner::class)->provision($container);

        $this->assertSame(ContainerStatus::Paused, $container->fresh()->status);
    }

    public function test_a_deploy_that_fails_after_a_pause_leaves_the_container_paused(): void
    {
        Queue::fake();
        [, $container] = $this->container(ContainerStatus::Paused);

        (new ProvisionContainerJob($container))->failed(new RuntimeException('timed out'));

        $this->assertSame(ContainerStatus::Paused, $container->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_the_container_list_does_not_query_per_container(): void
    {
        [$user, $first] = $this->container(ContainerStatus::Paused);
        $url = "/api/v1/workspaces/{$first->workspace_id}/containers";
        $this->actingAs($user);
        $this->awaitingDns($first, 'data.one.com');
        $count = function () use ($url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson($url)->assertOk();
            DB::disableQueryLog();

            // The plan's prices are read per container already, and the first request in five minutes records
            // when the user was last seen: neither is what this test is about.
            return count(array_filter(DB::getQueryLog(), fn (array $q) => ! str_contains($q['query'], 'plan_prices') && ! str_contains($q['query'], 'last_seen_at')));
        };
        $one = $count();

        foreach (['data.two.com', 'data.three.com'] as $host) {
            $container = $this->makeContainer($first->workspace);
            $container->forceFill(['status' => ContainerStatus::Paused])->saveQuietly();
            $this->awaitingDns($container, $host);
        }

        $this->assertSame($one, $count());
        $rows = $this->getJson($url)->assertJsonCount(3, 'data')->json('data');
        $this->assertSame(['awaiting_dns', 'awaiting_dns', 'awaiting_dns'], array_column(array_column($rows, 'move'), 'status'));
        $this->assertSame(['dns_pending', 'dns_pending', 'dns_pending'], array_column($rows, 'resume_blocked'));
    }

    private function awaitingDns(Container $container, string $host): void
    {
        $move = ContainerMove::factory()->for($container)->status(ContainerMoveStatus::AwaitingDns)
            ->create(['from_region_id' => Region::where('code', 'global')->value('id'), 'to_region_id' => $container->region_id]);
        $domain = $container->domains()->create(['host' => $host, 'kind' => 'custom', 'record_type' => 'cname', 'expected_target' => 'eu.trk.example.io', 'status' => 'pending_dns']);
        $domain->forceFill(['container_move_id' => $move->id])->saveQuietly();
    }
}
