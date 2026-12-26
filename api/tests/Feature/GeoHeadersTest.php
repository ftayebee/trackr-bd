<?php

namespace Tests\Feature;

use App\Enums\ContainerStatus;
use App\Enums\WorkspaceRole;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\User;
use App\Services\Gateway\GatewayRoutes;
use App\Services\Gateway\InMemoryRouteBus;
use App\Services\Gateway\RouteBus;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GeoHeadersTest extends TestCase
{
    private function bus(): InMemoryRouteBus
    {
        return app(RouteBus::class);
    }

    /** @return array{0: User, 1: Container} */
    private function runningContainer(): array
    {
        config(['platform.geo_headers' => true]);
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $container->forceFill([
            'status' => ContainerStatus::Running,
            'runtime' => ['port' => 49153, 'image' => 'img', 'preview_port' => 59153],
        ])->save();
        $container->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => 'active']);

        return [$user, $container->fresh()];
    }

    public function test_it_is_off_by_default_and_reports_availability(): void
    {
        [$user, $container] = $this->runningContainer();
        $this->actingAs($user);

        $this->getJson("/api/v1/containers/{$container->id}")->assertOk()
            ->assertJsonPath('data.geo_headers', false)->assertJsonPath('data.geo_headers_available', true);

        config(['platform.geo_headers' => false]);
        $this->getJson("/api/v1/workspaces/{$container->workspace_id}/containers")->assertOk()
            ->assertJsonPath('data.0.geo_headers', false)->assertJsonPath('data.0.geo_headers_available', false);
    }

    public function test_turning_it_on_and_off_publishes_tagging_routes_and_audits(): void
    {
        [$user, $container] = $this->runningContainer();
        $url = "/api/v1/containers/{$container->id}/geo-headers";
        $this->actingAs($user);

        $this->putJson($url, ['enabled' => true])->assertOk()->assertJsonPath('data.geo_headers', true)
            ->assertJsonPath('data.id', $container->id);

        $this->assertTrue($container->fresh()->geo_headers);
        $this->assertTrue($this->bus()->routes[$container->builtinHost()]['geo_headers']);
        $this->assertTrue($this->bus()->routes['data.shop.com']['geo_headers']);
        $this->assertArrayNotHasKey('geo_headers', $this->bus()->routes[$container->previewHost()], 'the preview server gets no GEO headers');
        $log = AuditLog::where('action', 'container.geo_headers_enabled')->sole();
        $this->assertSame([$user->id, ['name' => 'Main site']], [$log->actor_id, $log->properties]);

        app(GatewayRoutes::class)->syncAll();
        $this->assertTrue($this->bus()->routes[$container->builtinHost()]['geo_headers'], 'a full sync carries it too');

        $this->putJson($url, ['enabled' => false])->assertOk()->assertJsonPath('data.geo_headers', false);

        $this->assertFalse($this->bus()->routes[$container->builtinHost()]['geo_headers']);
        $this->assertFalse($this->bus()->routes['data.shop.com']['geo_headers']);
        $this->assertSame(['name' => 'Main site'], AuditLog::where('action', 'container.geo_headers_disabled')->sole()->properties);
    }

    public function test_the_platform_switch_controls_the_routes_and_keeps_the_stored_setting(): void
    {
        [$user, $container] = $this->runningContainer();
        $container->forceFill(['geo_headers' => true])->save();
        $onTaggingHosts = fn (): array => [
            $this->bus()->routes[$container->builtinHost()]['geo_headers'],
            $this->bus()->routes['data.shop.com']['geo_headers'],
        ];

        config(['platform.geo_headers' => false]);
        app(GatewayRoutes::class)->syncAll();
        $this->assertSame([false, false], $onTaggingHosts());
        $this->assertArrayNotHasKey('geo_headers', $this->bus()->routes[$container->previewHost()]);
        $this->actingAs($user)->getJson("/api/v1/containers/{$container->id}")->assertOk()
            ->assertJsonPath('data.geo_headers', true)->assertJsonPath('data.geo_headers_available', false);

        config(['platform.geo_headers' => true]);
        app(GatewayRoutes::class)->syncAll();
        $this->assertSame([true, true], $onTaggingHosts());
        $this->assertArrayNotHasKey('geo_headers', $this->bus()->routes[$container->previewHost()]);
    }

    public function test_setting_saves_answer_with_the_active_custom_domain_as_server_url(): void
    {
        [$user, $container] = $this->runningContainer();
        $url = "/api/v1/containers/{$container->id}";
        $this->actingAs($user);

        foreach ([
            $this->putJson("{$url}/geo-headers", ['enabled' => true]),
            $this->putJson("{$url}/web-gtm", ['web_gtm_id' => 'GTM-WEB1234']),
            $this->putJson("{$url}/config", ['gtm_config' => self::CONFIG]),
            $this->patchJson("{$url}/setup", ['step' => 'meta', 'done' => true]),
            $this->patchJson($url, ['name' => 'Shop']),
        ] as $response) {
            $response->assertOk()->assertJsonPath('data.server_url', 'https://data.shop.com')
                ->assertJsonCount(2, 'data.domains')->assertJsonPath('data.domains.1.records.0.value', 'eu.trk.example.io');
        }
    }

    public function test_it_cannot_be_enabled_while_unavailable_but_can_be_turned_off(): void
    {
        [$user, $container] = $this->runningContainer();
        $container->forceFill(['geo_headers' => true])->save();
        config(['platform.geo_headers' => false]);
        $url = "/api/v1/containers/{$container->id}/geo-headers";
        $this->actingAs($user);

        $this->putJson($url, ['enabled' => true])->assertUnprocessable()
            ->assertJsonValidationErrors(['enabled' => 'GEO headers are not available yet.']);
        $this->putJson($url, ['enabled' => false])->assertOk()->assertJsonPath('data.geo_headers', false);
        $this->putJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('enabled');
    }

    /** @return array<string, array{0: WorkspaceRole, 1: int}> */
    public static function roles(): array
    {
        return [
            'owner' => [WorkspaceRole::Owner, 200],
            'admin' => [WorkspaceRole::Admin, 200],
            'developer' => [WorkspaceRole::Developer, 200],
            'billing' => [WorkspaceRole::Billing, 403],
            'viewer' => [WorkspaceRole::Viewer, 403],
        ];
    }

    #[DataProvider('roles')]
    public function test_only_infrastructure_roles_can_change_it(WorkspaceRole $role, int $status): void
    {
        [, $container] = $this->runningContainer();
        $member = User::factory()->create();
        $container->workspace->addMember($member, $role);

        $this->actingAs($member)->putJson("/api/v1/containers/{$container->id}/geo-headers", ['enabled' => true])->assertStatus($status);

        $this->assertSame($status === 200, $container->fresh()->geo_headers);
    }

    public function test_outsiders_guests_and_suspended_workspaces_are_refused(): void
    {
        [$user, $container] = $this->runningContainer();
        [$outsider] = $this->userWithWorkspace('Grace Hopper');
        $url = "/api/v1/containers/{$container->id}/geo-headers";

        $this->putJson($url, ['enabled' => true])->assertUnauthorized();
        $this->actingAs($outsider)->putJson($url, ['enabled' => true])->assertForbidden();
        $container->workspace->forceFill(['suspended_at' => now(), 'suspended_reason' => 'x'])->save();
        $this->actingAs($user)->putJson($url, ['enabled' => true])->assertForbidden()->assertJsonPath('error', 'workspace_suspended');

        $this->assertFalse($container->fresh()->geo_headers);
    }
}
