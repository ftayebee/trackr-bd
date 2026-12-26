<?php

namespace Tests\Feature\Admin;

use App\Enums\ContainerStatus;
use App\Enums\WorkspaceRole;
use App\Events\WorkspaceSuspended;
use App\Jobs\DeprovisionContainerJob;
use App\Jobs\ProvisionContainerJob;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CustomersAdminTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->platformAdmin();
    }

    public function test_list_search_matches_owner_email_container_and_domain(): void
    {
        [$ada, $adaWs] = $this->userWithWorkspace('Ada Lovelace');
        [, $graceWs] = $this->userWithWorkspace('Grace Hopper');
        $container = $this->makeContainer($graceWs);
        $container->domains()->create(['host' => 'track.navy.example', 'kind' => 'custom', 'expected_target' => 'x', 'status' => 'pending_dns']);

        $this->actingAs($this->admin);
        $this->getJson('/api/v1/admin/customers?q='.urlencode($ada->email))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $adaWs->id)
            ->assertJsonPath('data.0.owner.email', $ada->email);
        $this->getJson('/api/v1/admin/customers?q='.$container->public_id)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $graceWs->id);
        $this->getJson('/api/v1/admin/customers?q=navy.example')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $graceWs->id);
        $this->getJson('/api/v1/admin/customers?q=Ada')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.containers_by_status', []);
    }

    public function test_detail_shows_members_containers_and_domains(): void
    {
        [, $ws] = $this->userWithWorkspace();
        $this->makeContainer($ws);

        $this->actingAs($this->admin)->getJson("/api/v1/admin/customers/{$ws->id}")->assertOk()
            ->assertJsonPath('data.members.0.role', 'owner')
            ->assertJsonPath('data.containers.0.plan.code', 'free')
            ->assertJsonPath('data.containers.0.period_requests', 0)
            ->assertJsonPath('data.billing', null)
            ->assertJsonCount(1, 'data.domains');
    }

    public function test_change_owner_swaps_roles(): void
    {
        [$ada, $ws] = $this->userWithWorkspace();
        $bob = User::factory()->create();
        $ws->addMember($bob, WorkspaceRole::Developer);

        $this->actingAs($this->admin)->patchJson("/api/v1/admin/customers/{$ws->id}", ['owner_id' => $bob->id, 'billing_country' => 'bd'])
            ->assertOk()->assertJsonPath('data.owner.id', $bob->id)->assertJsonPath('data.billing_country', 'BD');

        $this->assertSame('owner', $bob->roleIn($ws)->value);
        $this->assertSame('admin', $ada->roleIn($ws)->value);
        $this->assertSame(1, AuditLog::where('action', 'workspace.owner_changed')->count());
    }

    public function test_change_owner_to_non_member_422(): void
    {
        [, $ws] = $this->userWithWorkspace();
        $stranger = User::factory()->create();

        $this->actingAs($this->admin)->patchJson("/api/v1/admin/customers/{$ws->id}", ['owner_id' => $stranger->id])
            ->assertUnprocessable()->assertJsonValidationErrors('owner_id');
    }

    public function test_suspend_disables_containers_and_records_previous_status(): void
    {
        Queue::fake();
        [, $ws] = $this->userWithWorkspace();
        $running = $this->makeContainer($ws);
        $running->forceFill(['status' => ContainerStatus::Running, 'gtm_config' => self::CONFIG])->saveQuietly();
        $paused = $this->makeContainer($ws);
        $paused->forceFill(['status' => ContainerStatus::Paused])->saveQuietly();

        $this->actingAs($this->admin)->postJson("/api/v1/admin/customers/{$ws->id}/suspend", ['reason' => 'Unpaid invoices'])
            ->assertOk()->assertJsonPath('data.suspended_reason', 'Unpaid invoices');

        $running->refresh();
        $paused->refresh();
        $this->assertSame(ContainerStatus::Disabled, $running->status);
        $this->assertSame('running', $running->status_before_suspend);
        $this->assertSame('Unpaid invoices', $running->status_reason);
        $this->assertSame(ContainerStatus::Disabled, $paused->status);
        $this->assertSame('paused', $paused->status_before_suspend);
        $this->assertNotNull($ws->fresh()->suspended_at);
        Queue::assertPushed(DeprovisionContainerJob::class);
        $this->assertSame(1, AuditLog::where('action', 'workspace.suspended')->count());
    }

    public function test_suspend_requires_reason(): void
    {
        [, $ws] = $this->userWithWorkspace();

        $this->actingAs($this->admin)->postJson("/api/v1/admin/customers/{$ws->id}/suspend", [])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
    }

    public function test_unsuspend_restores_previous_status(): void
    {
        Queue::fake();
        [, $ws] = $this->userWithWorkspace();
        $running = $this->makeContainer($ws);
        $running->forceFill(['status' => ContainerStatus::Running, 'gtm_config' => self::CONFIG])->saveQuietly();
        $paused = $this->makeContainer($ws);
        $paused->forceFill(['status' => ContainerStatus::Paused])->saveQuietly();
        $adminDisabled = $this->makeContainer($ws);
        $adminDisabled->forceFill(['status' => ContainerStatus::Disabled, 'status_reason' => 'Abuse'])->saveQuietly();

        $this->actingAs($this->admin);
        $this->postJson("/api/v1/admin/customers/{$ws->id}/suspend", ['reason' => 'Unpaid'])->assertOk();
        $this->postJson("/api/v1/admin/customers/{$ws->id}/unsuspend")->assertOk()->assertJsonPath('data.suspended', false);

        $this->assertSame(ContainerStatus::Running, $running->fresh()->status);
        $this->assertNull($running->fresh()->status_before_suspend);
        $this->assertNull($running->fresh()->status_reason);
        $this->assertSame(ContainerStatus::Paused, $paused->fresh()->status);
        $this->assertSame(ContainerStatus::Disabled, $adminDisabled->fresh()->status);
        $this->assertSame('Abuse', $adminDisabled->fresh()->status_reason);
        $this->assertNull($ws->fresh()->suspended_at);
        Queue::assertPushed(ProvisionContainerJob::class, 1);
    }

    public function test_suspended_workspace_member_mutations_get_403(): void
    {
        [$ada, $ws] = $this->userWithWorkspace();
        $container = $this->makeContainer($ws);
        $ws->forceFill(['suspended_at' => now(), 'suspended_reason' => 'Unpaid'])->save();

        $this->actingAs($ada);
        $this->postJson("/api/v1/workspaces/{$ws->id}/containers", ['name' => 'x', 'region' => 'global'])
            ->assertForbidden()->assertJsonPath('error', 'workspace_suspended')
            ->assertJsonPath('message', 'This workspace is suspended: Unpaid');
        $this->patchJson("/api/v1/containers/{$container->id}", ['name' => 'Renamed'])->assertForbidden();
        $this->putJson("/api/v1/containers/{$container->id}/config", ['config' => self::CONFIG])->assertForbidden();
        $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'track.example.com'])->assertForbidden();
        $this->postJson("/api/v1/workspaces/{$ws->id}/invitations", ['email' => 'x@example.com', 'role' => 'viewer'])->assertForbidden();
        $this->deleteJson("/api/v1/containers/{$container->id}")->assertForbidden();
    }

    public function test_suspended_workspace_reads_still_work(): void
    {
        [$ada, $ws] = $this->userWithWorkspace();
        $container = $this->makeContainer($ws);
        $ws->forceFill(['suspended_at' => now(), 'suspended_reason' => 'Unpaid'])->save();

        $this->actingAs($ada);
        $this->getJson("/api/v1/workspaces/{$ws->id}/containers")->assertOk();
        $this->getJson("/api/v1/containers/{$container->id}")->assertOk();
        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('workspaces.0.suspended', true)->assertJsonPath('workspaces.0.suspended_reason', 'Unpaid');
    }

    public function test_suspend_dispatches_event(): void
    {
        Event::fake([WorkspaceSuspended::class]);
        [, $ws] = $this->userWithWorkspace();

        $this->actingAs($this->admin)->postJson("/api/v1/admin/customers/{$ws->id}/suspend", ['reason' => 'x'])->assertOk();

        Event::assertDispatched(WorkspaceSuspended::class, fn ($e) => $e->workspace->is($ws));
    }

    public function test_delete_customer_tears_down_containers(): void
    {
        Queue::fake();
        [$ada, $ws] = $this->userWithWorkspace();
        $container = $this->makeContainer($ws);

        $this->actingAs($this->admin)->deleteJson("/api/v1/admin/customers/{$ws->id}")->assertNoContent();

        $this->assertSoftDeleted($ws);
        $this->assertSoftDeleted($container);
        $this->assertNull($ada->fresh()->current_workspace_id);
        Queue::assertPushed(DeprovisionContainerJob::class);
    }

    public function test_activity_lists_workspace_audit_logs(): void
    {
        [, $ws] = $this->userWithWorkspace();
        AuditLog::record('workspace.renamed', $ws, $ws);
        AuditLog::record('workspace.renamed', $ws, Workspace::createFor(User::factory()->create(), 'Other'));

        $this->actingAs($this->admin)->getJson("/api/v1/admin/customers/{$ws->id}/activity")->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
