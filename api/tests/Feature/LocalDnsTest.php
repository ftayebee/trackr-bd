<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Models\Container;
use App\Models\User;
use App\Services\Dns\ResolverPool;
use Tests\TestCase;

class LocalDnsTest extends TestCase
{
    private const HOST = 'track.shop.localhost';

    private function localMode(): void
    {
        config(['platform.dns.resolvers' => ['local']]);
        $this->app->forgetInstance(ResolverPool::class);
    }

    /** @return array{0: User, 1: Container, 2: string} user, container, domain id */
    private function withDomain(): array
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $this->actingAs($user);
        $id = $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => self::HOST])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_dns')
            ->assertJsonPath('data.dns_simulated', true)
            ->json('data.id');

        return [$user, $container, $id];
    }

    private function simulate(string $id, string $action)
    {
        return $this->postJson("/api/v1/domains/{$id}/simulate-dns", ['action' => $action]);
    }

    public function test_endpoint_404_unless_local_mode(): void
    {
        $this->localMode();
        [, , $id] = $this->withDomain();

        config(['platform.dns.resolvers' => ['cloudflare', 'google']]);
        $this->app->forgetInstance(ResolverPool::class);

        $this->simulate($id, 'correct_cname')->assertNotFound();
        $this->getJson("/api/v1/domains/{$id}")->assertJsonPath('data.dns_simulated', false);
    }

    public function test_correct_cname_leads_to_dns_ok_then_issuer(): void
    {
        $this->localMode();
        [, , $id] = $this->withDomain();

        $this->simulate($id, 'correct_cname')
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.observed.resolvers.local.cname.0', 'eu.trk.example.io');
    }

    public function test_wrong_cname_is_dns_mismatch_with_observed_value(): void
    {
        $this->localMode();
        [, , $id] = $this->withDomain();

        $res = $this->simulate($id, 'wrong_cname')->assertOk()->assertJsonPath('data.status', 'dns_mismatch');
        $this->assertStringContainsString('wrong.example.net', $res->json('data.status_reason'));
    }

    public function test_cloudflare_proxy_is_proxied_detected(): void
    {
        $this->localMode();
        [, , $id] = $this->withDomain();

        $this->simulate($id, 'cloudflare_proxy')->assertOk()->assertJsonPath('data.status', 'proxied_detected');
    }

    public function test_blocking_caa_is_caa_blocked(): void
    {
        $this->localMode();
        [, , $id] = $this->withDomain();

        $res = $this->simulate($id, 'blocking_caa')->assertOk()->assertJsonPath('data.status', 'caa_blocked');
        $this->assertStringContainsString('digicert.com', $res->json('data.status_reason'));
    }

    public function test_clear_removes_records_and_unknown_action_is_rejected(): void
    {
        $this->localMode();
        [, , $id] = $this->withDomain();
        $this->simulate($id, 'wrong_cname')->assertJsonPath('data.status', 'dns_mismatch');

        $this->simulate($id, 'clear')->assertOk()->assertJsonPath('data.status', 'pending_dns');
        $this->simulate($id, 'drop_tables')->assertUnprocessable();
    }

    public function test_localhost_hosts_rejected_outside_local_mode(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $this->fakeDns([]);

        $this->actingAs($user)->postJson("/api/v1/containers/{$container->id}/domains", ['host' => self::HOST])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('host');
    }

    public function test_only_workspace_members_with_infrastructure_rights_can_simulate(): void
    {
        $this->localMode();
        [, $container, $id] = $this->withDomain();
        $viewer = User::factory()->create();
        $container->workspace->addMember($viewer, WorkspaceRole::Viewer);

        $this->actingAs($viewer)->postJson("/api/v1/domains/{$id}/simulate-dns", ['action' => 'correct_cname'])
            ->assertForbidden();
    }
}
