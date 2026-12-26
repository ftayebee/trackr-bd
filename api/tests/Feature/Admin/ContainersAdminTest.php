<?php

namespace Tests\Feature\Admin;

use App\Enums\ContainerMoveStatus;
use App\Enums\ContainerStatus;
use App\Jobs\DeprovisionContainerJob;
use App\Jobs\ProvisionContainerJob;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\ContainerMove;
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
        $this->assertSame(['name' => 'Main site', 'via' => 'admin'], AuditLog::where('action', 'container.paused')->sole()->properties);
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

    public function test_resume_is_refused_while_a_region_move_is_in_flight(): void
    {
        Queue::fake();
        $c = $this->container(ContainerStatus::Paused);
        $move = ContainerMove::factory()->for($c)->create();

        foreach ([ContainerMoveStatus::Queued, ContainerMoveStatus::Checking, ContainerMoveStatus::Switching] as $status) {
            $move->forceFill(['status' => $status])->save();
            $this->postJson("/api/v1/admin/containers/{$c->id}/resume")->assertStatus(409)->assertJsonPath('error', 'move_in_progress');
        }
        $this->assertSame(ContainerStatus::Paused, $c->fresh()->status);

        $move->forceFill(['status' => ContainerMoveStatus::Failed])->save();
        $this->postJson("/api/v1/admin/containers/{$c->id}/resume")->assertOk()->assertJsonPath('data.move', null);
        $this->assertNotNull($move->fresh()->closed_at);
        $this->assertSame(['name' => 'Main site', 'via' => 'admin'], AuditLog::where('action', 'container.resumed')->sole()->properties);
    }

    public function test_resume_is_allowed_while_a_move_waits_for_dns(): void
    {
        Queue::fake();
        $c = $this->container(ContainerStatus::Paused);
        $move = ContainerMove::factory()->for($c)->status(ContainerMoveStatus::AwaitingDns)->create();
        $domain = $c->domains()->create(['host' => 'sst.shop.com', 'kind' => 'custom', 'expected_target' => 'x', 'status' => 'pending_dns']);
        $domain->forceFill(['container_move_id' => $move->id])->saveQuietly();

        $this->postJson("/api/v1/admin/containers/{$c->id}/resume")->assertOk()->assertJsonPath('data.status', 'provisioning');

        $this->assertSame(ContainerMoveStatus::AwaitingDns, $move->fresh()->status);
        Queue::assertPushed(ProvisionContainerJob::class, 1);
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

    public function test_custom_requests_keep_an_account_on_free_with_a_bigger_shared_pool(): void
    {
        Notification::fake();
        $c = $this->container(ContainerStatus::Running);
        $second = $this->makeContainer($c->workspace);
        Plan::where('code', 'free')->update(['request_limit' => 15_000, 'container_limit' => 2]);
        DB::table('usage_hourly')->insert([
            ['container_id' => $c->id, 'hour' => now()->startOfHour(), 'requests' => 12_000],
            ['container_id' => $second->id, 'hour' => now()->startOfHour(), 'requests' => 8_000],
        ]);
        app(LimitEvaluator::class)->evaluate($c->workspace->fresh());
        $this->assertSame('blocked', $second->fresh()->limit_state, '20k of a 15k pool blocks every container of the account');

        $this->putJson("/api/v1/admin/customers/{$c->workspace_id}/limits", ['request_limit' => 50_000])->assertOk()
            ->assertJsonPath('data.plan.code', 'free')
            ->assertJsonPath('data.plan.limits.requests', 50_000)
            ->assertJsonPath('data.plan.request_limit_override', 50_000)
            ->assertJsonPath('data.plan.usage.requests', 20_000);
        $this->assertSame('ok', $c->fresh()->limit_state);
        $this->assertSame('ok', $second->fresh()->limit_state);
        $this->assertSame(['requests' => null], AuditLog::where('action', 'workspace.limits_changed')->sole()->properties['before']);
        $this->getJson("/api/v1/admin/containers/{$c->id}")->assertJsonPath('data.usage.limit', 50_000)
            ->assertJsonPath('data.usage.requests', 20_000)->assertJsonPath('data.usage.container_requests', 12_000);

        $this->putJson("/api/v1/admin/customers/{$c->workspace_id}/limits", ['request_limit' => null])->assertOk()
            ->assertJsonPath('data.plan.limits.requests', 15_000);
        $this->assertSame('blocked', $c->fresh()->limit_state);

        $this->putJson("/api/v1/admin/customers/{$c->workspace_id}/limits", ['request_limit' => 0])->assertUnprocessable()
            ->assertJsonValidationErrors('request_limit');
        $this->putJson("/api/v1/admin/customers/{$c->workspace_id}/limits", [])->assertUnprocessable();
    }

    public function test_custom_domains_for_one_container_over_the_plan(): void
    {
        $c = $this->container(ContainerStatus::Running);
        Plan::where('code', 'free')->update(['domain_limit' => 1]);
        foreach (['a.shop.test', 'b.shop.test'] as $host) {
            $c->domains()->create(['host' => $host, 'kind' => 'custom', 'expected_target' => 'eu.trk.test', 'status' => 'active']);
        }
        app(DomainLimits::class)->check($c->fresh());
        $this->assertNotNull($c->fresh()->domains_grace_until, 'two domains on a one-domain plan');

        $this->putJson("/api/v1/admin/containers/{$c->id}/limits", ['domain_limit' => 2])->assertOk()
            ->assertJsonPath('data.limits.domains', 2)
            ->assertJsonPath('data.limits.custom', true)
            ->assertJsonPath('data.limit_overrides', ['domains' => 2]);
        $this->assertNull($c->fresh()->domains_grace_until);
        $this->assertSame(['domains' => null], AuditLog::where('action', 'container.limits_changed')->sole()->properties['before']);

        $this->putJson("/api/v1/admin/containers/{$c->id}/limits", ['domain_limit' => null])->assertOk()
            ->assertJsonPath('data.limits.domains', 1)->assertJsonPath('data.limits.custom', false);
        $this->assertNotNull($c->fresh()->domains_grace_until);
        $this->putJson("/api/v1/admin/containers/{$c->id}/limits", ['domain_limit' => -1])->assertUnprocessable()
            ->assertJsonValidationErrors('domain_limit');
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

    public function test_comp_puts_every_container_of_the_account_on_the_plan(): void
    {
        $c = $this->container(ContainerStatus::AwaitingConfig, false);
        $second = $this->makeContainer($c->workspace);
        $until = now()->addMonth()->toDateString();
        $business = Plan::where('code', 'business')->value('id');

        $this->postJson("/api/v1/admin/customers/{$c->workspace_id}/comp", ['plan' => 'business', 'until' => $until])->assertOk()
            ->assertJsonPath('data.plan.code', 'business')
            ->assertJsonPath('data.plan.comp.plan', 'business');

        $ws = $c->workspace->fresh();
        $this->assertSame($business, $ws->comped_plan_id);
        $this->assertSame($until, $ws->comped_until->toDateString());
        $this->assertSame([$business, $business], [$c->fresh()->plan_id, $second->fresh()->plan_id]);
        $this->assertSame(1, AuditLog::where('action', 'workspace.comped')->count());
        $this->getJson("/api/v1/admin/containers/{$c->id}")->assertJsonPath('data.workspace.comp.plan', 'business');

        $this->deleteJson("/api/v1/admin/customers/{$c->workspace_id}/comp")->assertOk()->assertJsonPath('data.plan.code', 'free')
            ->assertJsonPath('data.plan.comp', null);
        $this->assertSame('free', $second->fresh()->plan->code);
    }

    public function test_comp_until_must_be_in_the_future(): void
    {
        $c = $this->container(ContainerStatus::AwaitingConfig, false);

        $this->postJson("/api/v1/admin/customers/{$c->workspace_id}/comp", ['plan' => 'pro', 'until' => now()->subDay()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('until');
    }

    public function test_comp_expiry_returns_the_account_to_free(): void
    {
        $c = $this->container(ContainerStatus::AwaitingConfig, false, 'pro');
        $pro = Plan::where('code', 'pro')->first();
        $c->workspace->forceFill(['comped_plan_id' => $pro->id, 'comped_until' => now()->subMinute()])->save();
        $open = $this->container(ContainerStatus::AwaitingConfig, false, 'pro');
        $open->workspace->forceFill(['comped_plan_id' => $pro->id, 'comped_until' => null])->save();

        $this->artisan('billing:expire-comps')->assertSuccessful();

        $ws = $c->workspace->fresh();
        $this->assertSame('free', $c->fresh()->plan->code);
        $this->assertNull($ws->comped_plan_id);
        $this->assertNull($ws->comped_until);
        $this->assertSame('pro', $open->fresh()->plan->code);
        $this->assertSame(1, AuditLog::where('action', 'workspace.comp_expired')->count());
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
