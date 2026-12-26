<?php

namespace Tests\Feature;

use App\Enums\ContainerStatus;
use App\Enums\DomainStatus;
use App\Jobs\MoveContainerRegionJob;
use App\Models\Container;
use App\Models\ContainerMove;
use App\Models\Domain;
use App\Models\Region;
use App\Models\User;
use App\Services\ContainerMover;
use App\Services\Gateway\InMemoryRouteBus;
use App\Services\Gateway\RouteBus;
use App\Services\Runtime\ContainerProvisioner;
use App\Support\Settings;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\Support\FakeDocker;
use Tests\TestCase;

/** The product as seeded: Asia is the only region for new containers, and the three retired regions keep serving. */
class SingleRegionTest extends TestCase
{
    /** @return array{0: User, 1: Container} */
    private function pausedIn(string $region): array
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace, $region, 'pro');
        $container->forceFill(['status' => ContainerStatus::Paused, 'gtm_config' => self::CONFIG, 'gtm_container_id' => 'GTM-TEST1234'])->save();

        return [$user, $container->fresh()];
    }

    private function bus(): InMemoryRouteBus
    {
        return app(RouteBus::class);
    }

    /** The real provisioner on a fake Docker: the simulated one publishes no running route. */
    private function useDocker(): void
    {
        config(['platform.provisioner' => 'docker', 'platform.docker.ready_timeout' => 5]);
        $this->app->forgetInstance(ContainerProvisioner::class);
        Sleep::fake(syncWithCarbon: true);
        Http::fake(['127.0.0.1:*/healthz' => Http::response('ok')]);
        FakeDocker::install();
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_26_202033_single_asia_region.php');
    }

    /** @return array<string, array{0: string, 1: string, 2: bool}> */
    private function regionStates(): array
    {
        return Region::orderBy('code')->get()->mapWithKeys(fn (Region $r) => [$r->code => [$r->name, $r->location, $r->active]])->all();
    }

    public function test_only_asia_is_offered_for_new_containers(): void
    {
        $response = $this->getJson('/api/v1/regions')->assertOk();

        $response->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'global')->assertJsonPath('data.0.name', 'Asia')
            ->assertJsonPath('data.0.location', 'Asia')->assertJsonPath('data.0.active', true)
            ->assertJsonPath('data.0.ingress_host', 'global.trk.example.io');
    }

    public function test_creating_a_container_in_a_retired_region_returns_422(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();

        $this->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'Shop', 'region' => 'eu'])
            ->assertUnprocessable()->assertJsonValidationErrors('region');

        $this->assertSame(0, Container::count());
    }

    public function test_a_retired_region_container_can_move_only_to_asia(): void
    {
        [$user, $container] = $this->pausedIn('eu');
        $this->actingAs($user);

        $options = $this->getJson("/api/v1/containers/{$container->id}/region-options")->assertOk();
        $options->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'global')->assertJsonPath('data.0.name', 'Asia');

        $this->postJson("/api/v1/containers/{$container->id}/region", ['region' => 'global'])->assertAccepted()
            ->assertJsonPath('data.region.code', 'global')->assertJsonPath('data.region.active', true);
        $this->assertSame("{$container->public_id}.global.trk.example.io", $container->domains()->sole()->host);
    }

    /** @return array{0: Container, 1: Domain} moved from retired Europe to Asia, with its custom domain waiting for DNS */
    private function movedToAsiaAwaitingDns(): array
    {
        Notification::fake();
        [$user, $container] = $this->pausedIn('eu');
        $domain = $container->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'record_type' => 'cname', 'expected_target' => 'eu.trk.example.io', 'status' => 'active']);
        $this->actingAs($user)->postJson("/api/v1/containers/{$container->id}/region", ['region' => 'global'])->assertAccepted()
            ->assertJsonPath('data.region.code', 'global')->assertJsonPath('data.move.status', 'awaiting_dns');

        return [$container, $domain];
    }

    public function test_a_move_waiting_for_dns_can_go_back_to_the_retired_region(): void
    {
        [$container, $domain] = $this->movedToAsiaAwaitingDns();

        $this->getJson("/api/v1/containers/{$container->id}/region-options")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'eu')->assertJsonPath('data.0.active', false);
        $this->postJson("/api/v1/containers/{$container->id}/region", ['region' => 'eu'])->assertAccepted()
            ->assertJsonPath('data.region.code', 'eu')->assertJsonPath('data.move.status', 'awaiting_dns')
            ->assertJsonPath('data.move.pending_domains.0.id', $domain->id)
            ->assertJsonPath('data.move.pending_domains.0.record.value', 'eu.trk.example.io');
        $this->assertSame(1, ContainerMove::whereNull('closed_at')->count());

        $this->fakeDns(['CNAME data.shop.com' => [['CNAME', 'eu.trk.example.io.']]]);
        $this->postJson("/api/v1/domains/{$domain->id}/verify")->assertOk()->assertJsonPath('data.status', 'active');
        $this->getJson("/api/v1/containers/{$container->id}")->assertJsonPath('data.move', null)->assertJsonPath('data.can_resume', true);
    }

    public function test_going_back_fails_with_a_way_forward_when_dns_verifies_before_the_job_runs(): void
    {
        [$container, $domain] = $this->movedToAsiaAwaitingDns();
        Queue::fake([MoveContainerRegionJob::class]);
        $this->postJson("/api/v1/containers/{$container->id}/region", ['region' => 'eu'])->assertAccepted()->assertJsonPath('data.move.status', 'queued');
        $this->fakeDns(['CNAME data.shop.com' => [['CNAME', 'global.trk.example.io.']]]);
        $this->postJson("/api/v1/domains/{$domain->id}/verify")->assertOk()->assertJsonPath('data.status', 'active');

        Queue::pushed(MoveContainerRegionJob::class)->sole()->handle(app(ContainerMover::class));

        $this->getJson("/api/v1/containers/{$container->id}")->assertOk()
            ->assertJsonPath('data.region.code', 'global')->assertJsonPath('data.move.status', 'failed')
            ->assertJsonPath('data.move.error', 'The move to Asia has finished, so Europe is not available any more. You can resume the container.')
            ->assertJsonPath('data.can_resume', true);
    }

    public function test_a_finished_move_cannot_go_back_to_the_retired_region(): void
    {
        [$container, $domain] = $this->movedToAsiaAwaitingDns();
        $this->fakeDns(['CNAME data.shop.com' => [['CNAME', 'global.trk.example.io.']]]);
        $this->postJson("/api/v1/domains/{$domain->id}/verify")->assertOk()->assertJsonPath('data.status', 'active');
        $this->postJson("/api/v1/containers/{$container->id}/resume")->assertOk();
        $this->postJson("/api/v1/containers/{$container->id}/pause")->assertOk();

        $this->getJson("/api/v1/containers/{$container->id}/region-options")->assertOk()->assertExactJson(['data' => []]);
        $this->postJson("/api/v1/containers/{$container->id}/region", ['region' => 'eu'])
            ->assertUnprocessable()->assertJsonValidationErrors('region');

        $this->assertSame(1, ContainerMove::count());
    }

    public function test_a_container_in_asia_has_nowhere_to_move(): void
    {
        [$user, $container] = $this->pausedIn('global');
        $this->actingAs($user);

        $this->getJson("/api/v1/containers/{$container->id}/region-options")->assertOk()->assertExactJson(['data' => []]);
        $this->postJson("/api/v1/containers/{$container->id}/region", ['region' => 'eu'])
            ->assertUnprocessable()->assertJsonValidationErrors('region');

        $this->assertSame(0, ContainerMove::count());
    }

    public function test_a_retired_region_is_marked_inactive_for_customers_and_admins(): void
    {
        [$user, $container] = $this->pausedIn('eu');
        $this->actingAs($user);

        $this->getJson("/api/v1/containers/{$container->id}")->assertOk()
            ->assertJsonPath('data.region.code', 'eu')->assertJsonPath('data.region.active', false);
        $this->getJson("/api/v1/workspaces/{$container->workspace_id}/containers")->assertOk()
            ->assertJsonPath('data.0.region.name', 'Europe')->assertJsonPath('data.0.region.active', false);

        $this->actingAs($this->platformAdmin())->getJson('/api/v1/admin/containers?region=eu')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.region.name', 'Europe')->assertJsonPath('data.0.region.active', false);
    }

    public function test_a_container_in_a_retired_region_pauses_and_resumes_on_its_own_hosts(): void
    {
        $this->useDocker();
        [$user, $container] = $this->pausedIn('eu');
        $container->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => 'active']);
        $hosts = ["{$container->public_id}.eu.trk.example.io", 'data.shop.com'];
        $states = fn (): array => array_map(fn (string $host) => $this->bus()->routes[$host]['state'], $hosts);
        $this->actingAs($user);

        $this->postJson("/api/v1/containers/{$container->id}/resume")->assertOk()->assertJsonPath('data.status', 'running');
        $this->assertSame(['running', 'running'], $states());
        $this->assertArrayHasKey("{$container->public_id}-preview.eu.trk.example.io", $this->bus()->routes);

        $this->postJson("/api/v1/containers/{$container->id}/pause")->assertOk()->assertJsonPath('data.status', 'paused');
        $this->assertSame(['paused', 'paused'], $states());
        $this->assertSame('eu', $container->fresh()->region->code);
    }

    public function test_a_custom_domain_in_a_retired_region_verifies_against_that_regions_host(): void
    {
        [$user, $container] = $this->pausedIn('eu');
        $domain = $container->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => 'pending_dns']);
        $this->fakeDns(['CNAME data.shop.com' => [['CNAME', 'eu.trk.example.io.']]]);

        $this->actingAs($user)->postJson("/api/v1/domains/{$domain->id}/verify")->assertOk()->assertJsonPath('data.status', 'active');

        $this->assertSame(DomainStatus::Active, $domain->fresh()->status);
    }

    public function test_an_admin_cannot_make_a_retired_region_the_default(): void
    {
        $this->actingAs($this->platformAdmin())->patchJson('/api/v1/admin/settings', ['defaults' => ['region' => 'eu']])
            ->assertUnprocessable()->assertJsonValidationErrors(['defaults.region' => 'Choose an active region.']);

        $this->assertSame('global', Settings::get('defaults.region'));
    }

    public function test_a_default_region_retired_later_falls_back_to_an_active_one(): void
    {
        $this->activateRegions('usw');
        Settings::set(['defaults.region' => 'usw'], $this->platformAdmin());
        Region::where('code', 'usw')->update(['active' => false]);
        [$user, $workspace] = $this->userWithWorkspace();

        $this->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'Shop'])
            ->assertCreated()->assertJsonPath('data.region.code', 'global');
    }

    public function test_the_migration_retires_the_old_regions_and_can_be_reversed(): void
    {
        $hosts = Region::orderBy('code')->pluck('ingress_host', 'code')->all();

        $this->migration()->down();
        $this->assertSame([
            'eu' => ['Europe', 'Falkenstein, DE', true],
            'global' => ['Global', 'Worldwide', true],
            'use' => ['US East', 'Ashburn, VA', true],
            'usw' => ['US West', 'Hillsboro, OR', true],
        ], $this->regionStates());

        Settings::set(['defaults.region' => 'use'], $this->platformAdmin());
        $this->assertSame('use', Settings::get('defaults.region'));
        $this->migration()->up();

        $this->assertSame([
            'eu' => ['Europe', 'Asia', false],
            'global' => ['Asia', 'Asia', true],
            'use' => ['US East', 'Asia', false],
            'usw' => ['US West', 'Asia', false],
        ], $this->regionStates());
        $this->assertSame($hosts, Region::orderBy('code')->pluck('ingress_host', 'code')->all());
        $this->assertSame('global', Settings::get('defaults.region'));
    }

    public function test_the_migration_skips_missing_regions_and_a_reseed_adds_them_retired(): void
    {
        $this->migration()->down();
        Region::whereIn('code', ['eu', 'use', 'usw'])->delete();

        $this->migration()->up();
        $this->assertSame(['global' => ['Asia', 'Asia', true]], $this->regionStates());

        $this->seed(CatalogSeeder::class);
        $this->assertSame(['eu' => false, 'global' => true, 'use' => false, 'usw' => false], array_map(fn (array $state) => $state[2], $this->regionStates()));
    }
}
