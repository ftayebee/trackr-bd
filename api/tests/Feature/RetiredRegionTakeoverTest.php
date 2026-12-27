<?php

namespace Tests\Feature;

use App\Enums\ContainerStatus;
use App\Enums\DomainStatus;
use App\Models\Container;
use App\Models\Region;
use App\Models\User;
use App\Services\DomainRebaser;
use App\Services\Gateway\InMemoryRouteBus;
use App\Services\Gateway\RouteBus;
use App\Services\Runtime\ContainerProvisioner;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use Tests\Support\FakeDocker;
use Tests\TestCase;

/**
 * Containers of the retired regions belong to Asia, the one region on offer, and keep the addresses they were
 * opened with: nothing a customer set up (built-in host, preview host, DNS records) changes.
 */
class RetiredRegionTakeoverTest extends TestCase
{
    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_27_120345_move_retired_region_containers_to_asia.php');
    }

    /** @return array{0: User, 1: Container} a paused container opened in retired Europe and taken over by Asia */
    private function takenOver(): array
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace, 'eu', 'pro');
        $container->forceFill(['status' => ContainerStatus::Paused, 'gtm_config' => self::CONFIG, 'gtm_container_id' => 'GTM-TEST1234'])->save();
        $this->migration()->up();

        return [$user, $container->fresh()];
    }

    private function bus(): InMemoryRouteBus
    {
        return app(RouteBus::class);
    }

    public function test_the_migration_moves_retired_region_containers_to_asia_and_back(): void
    {
        [, $workspace] = $this->userWithWorkspace();
        $old = $this->makeContainer($workspace, 'eu');
        $deleted = $this->makeContainer($workspace, 'use');
        $deleted->delete();
        $asia = $this->makeContainer($workspace, 'global');
        $domain = $old->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'record_type' => 'cname', 'expected_target' => 'eu.trk.example.io', 'status' => 'active']);
        $hosts = $old->domains()->orderBy('host')->pluck('host')->all();

        $this->migration()->up();

        $old->refresh();
        $this->assertSame(['global', 'eu'], [$old->region->code, $old->addressRegion->code]);
        $this->assertSame(['global', 'use'], [$deleted->fresh()->region->code, $deleted->fresh()->addressRegion->code]);
        $this->assertNull($asia->fresh()->address_region_id);
        $this->assertSame("{$old->public_id}.eu.trk.example.io", $old->builtinHost());
        $this->assertSame("{$old->public_id}-preview.eu.trk.example.io", $old->previewHost());
        $this->assertSame($hosts, $old->domains()->orderBy('host')->pluck('host')->all());
        $this->assertSame(['eu.trk.example.io', DomainStatus::Active], [$domain->fresh()->expected_target, $domain->fresh()->status]);

        $this->migration()->up();
        $this->assertSame('eu', $old->fresh()->addressRegion->code, 'running it twice changes nothing');

        $this->migration()->down();
        $this->assertSame(['eu', null], [$old->fresh()->region->code, $old->fresh()->address_region_id]);
        $this->assertSame('global', $asia->fresh()->region->code);
    }

    public function test_the_migration_moves_nothing_while_two_regions_are_on_offer(): void
    {
        [, $workspace] = $this->userWithWorkspace();
        $old = $this->makeContainer($workspace, 'eu');
        Region::where('code', 'use')->update(['active' => true]);

        $this->migration()->up();

        $this->assertSame(['eu', null], [$old->fresh()->region->code, $old->fresh()->address_region_id]);
    }

    public function test_a_taken_over_container_shows_asia_and_has_nowhere_to_move(): void
    {
        [$user, $container] = $this->takenOver();
        $this->actingAs($user);

        $this->getJson("/api/v1/containers/{$container->id}")->assertOk()
            ->assertJsonPath('data.region.code', 'global')->assertJsonPath('data.region.name', 'Asia')
            ->assertJsonPath('data.region.active', true);
        $this->getJson("/api/v1/containers/{$container->id}/region-options")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/workspaces/{$container->workspace_id}/containers")->assertOk()
            ->assertJsonPath('data.0.region.code', 'global');
    }

    public function test_a_taken_over_container_resumes_and_pauses_on_the_addresses_it_had(): void
    {
        config(['platform.provisioner' => 'docker', 'platform.docker.ready_timeout' => 5]);
        $this->app->forgetInstance(ContainerProvisioner::class);
        Sleep::fake(syncWithCarbon: true);
        Http::fake(['127.0.0.1:*/healthz' => Http::response('ok')]);
        FakeDocker::install();
        [$user, $container] = $this->takenOver();
        $container->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => 'active']);
        $hosts = ["{$container->public_id}.eu.trk.example.io", 'data.shop.com'];
        $states = fn (): array => array_map(fn (string $host) => $this->bus()->routes[$host]['state'], $hosts);
        $this->actingAs($user);

        $this->postJson("/api/v1/containers/{$container->id}/resume")->assertOk()->assertJsonPath('data.status', 'running');
        $this->assertSame(['running', 'running'], $states());
        $this->assertArrayHasKey("{$container->public_id}-preview.eu.trk.example.io", $this->bus()->routes);
        $this->assertArrayNotHasKey("{$container->public_id}.global.trk.example.io", $this->bus()->routes);

        $this->postJson("/api/v1/containers/{$container->id}/pause")->assertOk()->assertJsonPath('data.status', 'paused');
        $this->assertSame(['paused', 'paused'], $states());
    }

    public function test_a_new_custom_domain_on_a_taken_over_container_uses_the_address_it_had(): void
    {
        [$user, $container] = $this->takenOver();
        $this->fakeDns(['CNAME data.shop.com' => [['CNAME', 'eu.trk.example.io.']]]);

        $response = $this->actingAs($user)->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'data.shop.com'])->assertCreated();

        $response->assertJsonPath('data.expected_target', 'eu.trk.example.io')->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.records.0.type', 'CNAME')->assertJsonPath('data.records.0.value', 'eu.trk.example.io');
    }

    public function test_a_record_pointing_at_asias_address_does_not_verify_for_a_taken_over_container(): void
    {
        [$user, $container] = $this->takenOver();
        $domain = $container->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'record_type' => 'cname', 'expected_target' => 'eu.trk.example.io', 'status' => 'pending_dns']);
        $this->fakeDns(['CNAME data.shop.com' => [['CNAME', 'elsewhere.example.net.']]]);

        $this->actingAs($user)->postJson("/api/v1/domains/{$domain->id}/verify")->assertOk()->assertJsonPath('data.status', 'dns_mismatch');

        $this->assertSame(1, $domain->fresh()->check_attempts);
    }

    public function test_rebasing_the_tracking_domain_keeps_a_taken_over_container_on_its_old_regions_host(): void
    {
        [, $container] = $this->takenOver();
        config(['platform.tracking_base_domain' => 'trk.moved.example']);

        app(DomainRebaser::class)->rebase();

        $this->assertSame("{$container->public_id}.eu.trk.moved.example", $container->domains()->where('kind', 'builtin')->sole()->host);
    }

    public function test_a_real_move_gives_a_taken_over_container_the_destinations_addresses(): void
    {
        Notification::fake();
        [$user, $container] = $this->takenOver();
        $domain = $container->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'record_type' => 'cname', 'expected_target' => 'eu.trk.example.io', 'status' => 'active']);
        Region::where('code', 'use')->update(['active' => true]);

        $this->actingAs($user)->postJson("/api/v1/containers/{$container->id}/region", ['region' => 'use'])->assertAccepted()
            ->assertJsonPath('data.region.code', 'use')->assertJsonPath('data.move.status', 'awaiting_dns');

        $container->refresh();
        $this->assertNull($container->address_region_id);
        $this->assertSame("{$container->public_id}.use.trk.example.io", $container->builtinHost());
        $this->assertSame("{$container->public_id}.use.trk.example.io", $container->domains()->where('kind', 'builtin')->sole()->host);
        $this->assertSame('use.trk.example.io', $domain->fresh()->expected_target);
    }

    public function test_a_container_opened_now_has_asias_addresses(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();

        $id = $this->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'shop.com'])->assertCreated()->json('data.id');

        $container = Container::findOrFail($id);
        $this->assertNull($container->address_region_id);
        $this->assertSame("{$container->public_id}.global.trk.example.io", $container->builtinHost());
    }
}
