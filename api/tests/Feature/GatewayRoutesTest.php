<?php

namespace Tests\Feature;

use App\Enums\ContainerStatus;
use App\Http\Resources\ContainerResource;
use App\Models\Domain;
use App\Models\Region;
use App\Services\DomainRebaser;
use App\Services\Gateway\GatewayRoutes;
use App\Services\Gateway\InMemoryRouteBus;
use App\Services\Gateway\RouteBus;
use Tests\TestCase;

class GatewayRoutesTest extends TestCase
{
    private function bus(): InMemoryRouteBus
    {
        return app(RouteBus::class);
    }

    private function runningContainer(int $port = 49153)
    {
        [, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $container->forceFill(['status' => ContainerStatus::Running, 'runtime' => ['port' => $port, 'image' => 'img']])->save();

        return $container->fresh();
    }

    public function test_gateway_redis_connection_has_no_prefix(): void
    {
        $this->assertSame('', config('database.redis.gateway.options.prefix'));
        $this->assertSame('2', (string) config('database.redis.gateway.database'));
        $this->assertInstanceOf(InMemoryRouteBus::class, $this->bus(), 'tests must never talk to Redis');
    }

    public function test_route_for_running_container_has_upstream(): void
    {
        $container = $this->runningContainer();

        $this->assertSame([
            'container' => $container->public_id,
            'state' => 'running',
            'limit_state' => 'ok',
            'upstream' => '127.0.0.1:49153',
            'role' => 'tagging',
            'geo_headers' => false,
        ], app(GatewayRoutes::class)->routeFor($container));
    }

    public function test_running_container_with_preview_publishes_the_preview_host(): void
    {
        $container = $this->runningContainer();
        $container->forceFill(['runtime' => ['port' => 49153, 'image' => 'img', 'preview_port' => 59153]])->save();

        app(GatewayRoutes::class)->publishContainer($container);

        $route = $this->bus()->routes["{$container->public_id}-preview.eu.trk.example.io"];
        $this->assertSame('preview', $route['role']);
        $this->assertSame('127.0.0.1:59153', $route['upstream']);
        $this->assertSame('running', $route['state']);
        $this->assertSame('allow', $route['tls']);
        $this->assertSame('active', $route['domain_state']);
        $this->assertSame('tagging', $this->bus()->routes[$container->builtinHost()]['role']);

        config(['platform.docker.reach' => 'network']);
        $this->assertSame("trackr-{$container->public_id}-preview:8080", app(GatewayRoutes::class)->previewRouteFor($container->fresh())['upstream']);
    }

    public function test_no_preview_route_without_preview_port_or_when_stopped(): void
    {
        $container = $this->runningContainer();
        app(GatewayRoutes::class)->publishContainer($container);
        $this->assertArrayNotHasKey("{$container->public_id}-preview.eu.trk.example.io", $this->bus()->routes);

        $container->forceFill(['runtime' => ['port' => 49153, 'image' => 'img', 'preview_port' => 59153]])->save();
        app(GatewayRoutes::class)->publishContainer($container);
        $this->assertArrayHasKey("{$container->public_id}-preview.eu.trk.example.io", $this->bus()->routes);

        $container->forceFill(['status' => ContainerStatus::Paused])->save();
        app(GatewayRoutes::class)->publishContainer($container);
        $this->assertArrayNotHasKey("{$container->public_id}-preview.eu.trk.example.io", $this->bus()->routes);
    }

    public function test_route_hosts_include_the_preview_host_for_cleanup(): void
    {
        $container = $this->runningContainer();

        $this->assertContains("{$container->public_id}-preview.eu.trk.example.io", $container->routeHosts());
        $this->assertContains($container->builtinHost(), $container->routeHosts());
    }

    public function test_sync_all_includes_preview_hosts(): void
    {
        $container = $this->runningContainer();
        $container->forceFill(['runtime' => ['port' => 49153, 'image' => 'img', 'preview_port' => 59153]])->save();

        app(GatewayRoutes::class)->syncAll();

        $this->assertArrayHasKey("{$container->public_id}-preview.eu.trk.example.io", $this->bus()->routes);
    }

    public function test_network_reach_routes_to_the_container_name(): void
    {
        config(['platform.docker.reach' => 'network']);
        $container = $this->runningContainer();

        $this->assertSame("trackr-{$container->public_id}:8080", app(GatewayRoutes::class)->routeFor($container)['upstream']);
    }

    public function test_route_for_non_running_container_has_empty_upstream(): void
    {
        $container = $this->runningContainer();
        $container->forceFill(['status' => ContainerStatus::Error])->save();

        $route = app(GatewayRoutes::class)->routeFor($container->fresh());
        $this->assertSame('error', $route['state']);
        $this->assertSame('', $route['upstream']);
    }

    public function test_publish_container_writes_builtin_and_active_custom_hosts_only(): void
    {
        $container = $this->runningContainer();
        $container->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => 'active']);
        $container->domains()->create(['host' => 'sst.other.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => 'pending_dns']);
        $this->bus()->reset();

        app(GatewayRoutes::class)->publishContainer($container->fresh());

        $this->assertEqualsCanonicalizing(
            [$container->builtinHost(), 'data.shop.com'],
            array_keys($this->bus()->routes),
        );
        $this->assertSame('127.0.0.1:49153', $this->bus()->routes['data.shop.com']['upstream']);
    }

    public function test_domain_becoming_active_publishes_and_deleting_forgets(): void
    {
        $container = $this->runningContainer();
        $domain = $container->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => 'pending_dns']);
        $this->assertArrayNotHasKey('data.shop.com', $this->bus()->routes);

        $domain->forceFill(['status' => 'active'])->save();
        $this->assertSame('running', $this->bus()->routes['data.shop.com']['state']);

        $domain->forceFill(['status' => 'dns_mismatch'])->save();
        $this->assertArrayNotHasKey('data.shop.com', $this->bus()->routes, 'a domain that stops verifying must stop routing');

        $domain->forceFill(['status' => 'active'])->save();
        $domain->delete();
        $this->assertArrayNotHasKey('data.shop.com', $this->bus()->routes);
        $this->assertContains('data.shop.com', $this->bus()->published);
    }

    public function test_sync_all_replaces_everything(): void
    {
        $a = $this->runningContainer();
        [, $other] = $this->userWithWorkspace('Grace Hopper');
        $b = $this->makeContainer($other);
        $this->bus()->routes['stale.example'] = ['state' => 'running'];

        $count = app(GatewayRoutes::class)->syncAll();

        $this->assertSame(2, $count);
        $this->assertEqualsCanonicalizing([$a->builtinHost(), $b->builtinHost()], array_keys($this->bus()->routes));
        $this->assertSame('awaiting_config', $this->bus()->routes[$b->builtinHost()]['state']);
        $this->assertSame('*', end($this->bus()->published));
    }

    public function test_bus_failure_does_not_break_the_request(): void
    {
        $this->bus()->failing = true;
        [$user, $workspace] = $this->userWithWorkspace();
        $this->actingAs($user);

        $this->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'Shop', 'region' => 'global'])->assertCreated();
    }

    public function test_builtin_url_uses_public_scheme_and_port(): void
    {
        $container = $this->runningContainer()->load('region');

        config(['platform.gateway.public_scheme' => 'http', 'platform.gateway.public_port' => 8780]);
        $this->assertSame("http://{$container->builtinHost()}:8780", (new ContainerResource($container))->resolve()['builtin_url']);

        config(['platform.gateway.public_scheme' => 'https', 'platform.gateway.public_port' => null]);
        $this->assertSame("https://{$container->public_id}.eu.trk.example.io", (new ContainerResource($container))->resolve()['builtin_url']);
    }

    public function test_rebase_rewrites_region_and_builtin_hosts(): void
    {
        $container = $this->runningContainer();
        $custom = $container->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => 'active']);

        config(['platform.tracking_base_domain' => 'trk.localhost']);
        app(DomainRebaser::class)->rebase();

        $this->assertSame('eu.trk.localhost', Region::where('code', 'eu')->value('ingress_host'));
        $builtin = Domain::where('container_id', $container->id)->where('kind', 'builtin')->first();
        $this->assertSame("{$container->public_id}.eu.trk.localhost", $builtin->host);
        $this->assertSame('eu.trk.localhost', $builtin->expected_target);
        $this->assertSame('data.shop.com', $custom->fresh()->host, 'custom domains are the customer\'s and never rewritten');
    }

    private function customDomain($container, string $status): Domain
    {
        return $container->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => $status]);
    }

    public function test_builtin_route_has_tls_allow_and_active(): void
    {
        $container = $this->runningContainer();
        app(GatewayRoutes::class)->publishContainer($container);

        $route = $this->bus()->routes[$container->builtinHost()];
        $this->assertSame('allow', $route['tls']);
        $this->assertSame('active', $route['domain_state']);
    }

    public function test_issuing_domain_is_published_with_issuing_state(): void
    {
        $container = $this->runningContainer();
        $this->customDomain($container, 'issuing');

        $route = $this->bus()->routes['data.shop.com'];
        $this->assertSame('allow', $route['tls']);
        $this->assertSame('issuing', $route['domain_state']);
        $this->assertSame('active', $this->bus()->routes[$container->builtinHost()]['domain_state'], 'other hosts keep their own state');
    }

    public function test_active_domain_keeps_tls_allow(): void
    {
        $container = $this->runningContainer();
        $domain = $this->customDomain($container, 'issuing');
        $domain->forceFill(['status' => 'active'])->save();

        $route = $this->bus()->routes['data.shop.com'];
        $this->assertSame(['allow', 'active'], [$route['tls'], $route['domain_state']]);
    }

    public function test_failed_domain_is_forgotten(): void
    {
        $container = $this->runningContainer();
        $domain = $this->customDomain($container, 'issuing');
        $domain->forceFill(['status' => 'acme_failed'])->save();

        $this->assertArrayNotHasKey('data.shop.com', $this->bus()->routes);
    }

    public function test_schema_is_2_after_replace_all(): void
    {
        $container = $this->runningContainer();
        $this->customDomain($container, 'issuing');

        app(GatewayRoutes::class)->syncAll();

        $this->assertSame('2', RouteBus::SCHEMA);
        $this->assertSame('2', $this->bus()->schema);
        $this->assertSame('issuing', $this->bus()->routes['data.shop.com']['domain_state']);
        $this->assertSame('allow', $this->bus()->routes[$container->builtinHost()]['tls']);
    }
}
