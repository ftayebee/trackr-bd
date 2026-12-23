<?php

namespace Tests\Feature\Admin;

use App\Enums\ContainerStatus;
use App\Jobs\DeprovisionContainerJob;
use App\Jobs\ProvisionContainerJob;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\Plan;
use App\Models\User;
use App\Services\DomainLimits;
use App\Services\Usage\LimitEvaluator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ContainersAdminTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->platformAdmin();
        $this->actingAs($this->admin);
    }

    private function container(ContainerStatus $status, bool $config = true, string $plan = 'free'): Container
    {
        [, $ws] = $this->userWithWorkspace();
        $c = $this->makeContainer($ws, 'eu', $plan);
        $c->forceFill(['status' => $status, 'gtm_config' => $config ? self::CONFIG : null])->saveQuietly();

        return $c;
    }

    public function test_pause_from_running_stops_and_audits(): void
    {
        Queue::fake();
        $c = $this->container(ContainerStatus::Running);

        $this->postJson("/api/v1/admin/containers/{$c->id}/pause")->assertOk()->assertJsonPath('data.status', 'paused');

        Queue::assertPushed(DeprovisionContainerJob::class);
        $this->assertSame('admin', AuditLog::where('action', 'container.paused')->sole()->properties['via']);
    }

    public function test_pause_from_awaiting_config_is_409(): void
    {
        $c = $this->container(ContainerStatus::AwaitingConfig, false);

        $this->postJson("/api/v1/admin/containers/{$c->id}/pause")->assertStatus(409)->assertJsonPath('error', 'invalid_transition');
        $this->assertSame(ContainerStatus::AwaitingConfig, $c->fresh()->status);
    }

    public function test_resume_from_disabled_with_config_goes_provisioning(): void
    {
        Queue::fake();
        $c = $this->container(ContainerStatus::Disabled);
        $noConfig = $this->container(ContainerStatus::Paused, false);

        $this->postJson("/api/v1/admin/containers/{$c->id}/resume")->assertOk()->assertJsonPath('data.status', 'provisioning');
        $this->postJson("/api/v1/admin/containers/{$noConfig->id}/resume")->assertOk()->assertJsonPath('data.status', 'awaiting_config');

        Queue::assertPushed(ProvisionContainerJob::class, 1);
        $this->assertNull($c->fresh()->status_reason);
    }

    public function test_resume_refused_while_customer_suspended(): void
    {
        $c = $this->container(ContainerStatus::Disabled);
        $c->workspace->forceFill(['suspended_at' => now(), 'suspended_reason' => 'x'])->save();

        $this->postJson("/api/v1/admin/containers/{$c->id}/resume")->assertStatus(409)->assertJsonPath('error', 'workspace_suspended');
    }

    public function test_disable_requires_reason_and_sets_status_reason(): void
    {
        Queue::fake();
        $c = $this->container(ContainerStatus::Running);

        $this->postJson("/api/v1/admin/containers/{$c->id}/disable", [])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/containers/{$c->id}/disable", ['reason' => 'Phishing traffic'])->assertOk()
            ->assertJsonPath('data.status', 'disabled')->assertJsonPath('data.status_reason', 'Phishing traffic');
    }

    public function test_delete_tears_down(): void
    {
        Queue::fake();
        $c = $this->container(ContainerStatus::Running);

        $this->deleteJson("/api/v1/admin/containers/{$c->id}")->assertNoContent();

        $this->assertSoftDeleted($c);
        Queue::assertPushed(DeprovisionContainerJob::class);
        $this->assertSame(1, AuditLog::where('action', 'container.deleted')->count());
    }

    public function test_custom_limits_keep_a_container_on_free_with_higher_limits_and_clear_back_to_the_plan(): void
    {
        Notification::fake();
        $c = $this->container(ContainerStatus::Running);
        Plan::where('code', 'free')->update(['request_limit' => 15_000, 'domain_limit' => 1]);
        foreach (['a.shop.test', 'b.shop.test'] as $host) {
            $c->domains()->create(['host' => $host, 'kind' => 'custom', 'expected_target' => 'eu.trk.test', 'status' => 'active']);
        }
        DB::table('usage_hourly')->insert(['container_id' => $c->id, 'hour' => now()->startOfHour(), 'requests' => 20_000]);
        app(LimitEvaluator::class)->evaluate($c->fresh());
        app(DomainLimits::class)->check($c->fresh());
        $this->assertNotSame('ok', $c->fresh()->limit_state, '20k of 15k is over the Free limit');
        $this->assertNotNull($c->fresh()->domains_grace_until, 'two domains on a one-domain plan');

        $this->putJson("/api/v1/admin/containers/{$c->id}/limits", ['request_limit' => 50_000, 'domain_limit' => 2])->assertOk()
            ->assertJsonPath('data.plan.code', 'free')
            ->assertJsonPath('data.limits', ['requests' => 50_000, 'domains' => 2, 'custom' => true])
            ->assertJsonPath('data.limit_overrides', ['requests' => 50_000, 'domains' => 2])
            ->assertJsonPath('data.usage.limit', 50_000)
            ->assertJsonPath('data.usage.percent', 40);
        $c->refresh();
        $this->assertSame('ok', $c->limit_state);
        $this->assertNull($c->domains_grace_until);
        $this->assertSame(['requests' => null, 'domains' => null], AuditLog::where('action', 'container.limits_changed')->sole()->properties['before']);

        // Only one limit custom: the other is the plan's.
        $this->putJson("/api/v1/admin/containers/{$c->id}/limits", ['request_limit' => null, 'domain_limit' => 2])->assertOk()
            ->assertJsonPath('data.limits', ['requests' => 15_000, 'domains' => 2, 'custom' => true]);
        $this->putJson("/api/v1/admin/containers/{$c->id}/limits", ['request_limit' => null, 'domain_limit' => null])->assertOk()
            ->assertJsonPath('data.limits', ['requests' => 15_000, 'domains' => 1, 'custom' => false]);
        $this->assertNotSame('ok', $c->fresh()->limit_state);
        $this->assertNotNull($c->fresh()->domains_grace_until);

        $this->putJson("/api/v1/admin/containers/{$c->id}/limits", ['request_limit' => 0, 'domain_limit' => -1])->assertUnprocessable()
            ->assertJsonValidationErrors(['request_limit', 'domain_limit']);
        $this->putJson("/api/v1/admin/containers/{$c->id}/limits", [])->assertUnprocessable();
    }

    public function test_a_customer_can_add_domains_up_to_the_custom_limit(): void
    {
        [$owner, $ws] = $this->userWithWorkspace();
        $c = $this->makeContainer($ws);
        Plan::where('code', 'free')->update(['domain_limit' => 1]);
        $c->domains()->create(['host' => 'a.shop.test', 'kind' => 'custom', 'expected_target' => 'eu.trk.test', 'status' => 'active']);
        $c->forceFill(['domain_limit_override' => 2])->save();

        $this->actingAs($owner);
        $this->getJson("/api/v1/containers/{$c->id}")->assertOk()->assertJsonPath('data.limits.domains', 2);
        $this->postJson("/api/v1/containers/{$c->id}/domains", ['host' => 'track.example.com'])->assertSuccessful();
        $this->postJson("/api/v1/containers/{$c->id}/domains", ['host' => 'track2.example.com'])->assertUnprocessable()
            ->assertJsonPath('errors.host.0', 'This container allows 2 custom domains per container.');
    }

    public function test_comp_sets_plan_and_until(): void
    {
        $c = $this->container(ContainerStatus::AwaitingConfig, false);
        $until = now()->addMonth()->toDateString();

        $this->postJson("/api/v1/admin/containers/{$c->id}/comp", ['plan' => 'business', 'until' => $until])->assertOk()
            ->assertJsonPath('data.plan.code', 'business')
            ->assertJsonPath('data.comp.plan', 'business');

        $c->refresh();
        $this->assertSame(Plan::where('code', 'business')->value('id'), $c->plan_id);
        $this->assertSame(Plan::where('code', 'business')->value('id'), $c->comped_plan_id);
        $this->assertSame($until, $c->comped_until->toDateString());
        $this->assertSame(1, AuditLog::where('action', 'container.comped')->count());

        $this->deleteJson("/api/v1/admin/containers/{$c->id}/comp")->assertOk()->assertJsonPath('data.plan.code', 'free')
            ->assertJsonPath('data.comp', null);
    }

    public function test_comp_until_must_be_in_the_future(): void
    {
        $c = $this->container(ContainerStatus::AwaitingConfig, false);

        $this->postJson("/api/v1/admin/containers/{$c->id}/comp", ['plan' => 'pro', 'until' => now()->subDay()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('until');
    }

    public function test_comp_expiry_returns_to_free(): void
    {
        $c = $this->container(ContainerStatus::AwaitingConfig, false);
        $pro = Plan::where('code', 'pro')->first();
        $c->forceFill(['plan_id' => $pro->id, 'comped_plan_id' => $pro->id, 'comped_until' => now()->subMinute()])->save();
        $open = $this->container(ContainerStatus::AwaitingConfig, false);
        $open->forceFill(['plan_id' => $pro->id, 'comped_plan_id' => $pro->id, 'comped_until' => null])->save();

        $this->artisan('billing:expire-comps')->assertSuccessful();

        $c->refresh();
        $this->assertSame('free', $c->plan->code);
        $this->assertNull($c->comped_plan_id);
        $this->assertNull($c->comped_until);
        $this->assertSame('pro', $open->fresh()->plan->code);
        $this->assertSame(1, AuditLog::where('action', 'container.comp_expired')->count());
    }

    public function test_domain_check_runs_verifier(): void
    {
        Notification::fake();
        $c = $this->container(ContainerStatus::Running);
        $domain = $c->domains()->create([
            'host' => 'sst.shop.com', 'kind' => 'custom', 'expected_target' => $c->region->ingress_host,
            'status' => 'expired_unverified',
        ]);
        $this->fakeDns(['CNAME sst.shop.com' => [['CNAME', $c->region->ingress_host.'.']]]);

        $this->postJson("/api/v1/admin/domains/{$domain->id}/check")->assertOk()->assertJsonPath('data.status', 'active');

        $this->assertSame(1, AuditLog::where('action', 'domain.checked')->count());
    }

    public function test_filters_by_status_region_plan(): void
    {
        $running = $this->container(ContainerStatus::Running, true, 'pro');
        $this->container(ContainerStatus::Paused);

        $this->getJson('/api/v1/admin/containers?status=running')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $running->id)
            ->assertJsonPath('data.0.workspace.name', $running->workspace->name);
        $this->getJson('/api/v1/admin/containers?plan=pro')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/containers?region=eu')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/containers?region=usw')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/containers?q='.$running->public_id)->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_domains_list_failing_filter(): void
    {
        $c = $this->container(ContainerStatus::Running);
        $c->domains()->create(['host' => 'bad.shop.com', 'kind' => 'custom', 'expected_target' => 'x', 'status' => 'dns_mismatch']);
        $c->domains()->create(['host' => 'good.shop.com', 'kind' => 'custom', 'expected_target' => 'x', 'status' => 'active']);

        $this->getJson('/api/v1/admin/domains?failing=1')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.host', 'bad.shop.com')
            ->assertJsonPath('data.0.workspace.id', $c->workspace_id);
        $this->getJson('/api/v1/admin/domains?q=good')->assertOk()->assertJsonCount(1, 'data');
    }
}
