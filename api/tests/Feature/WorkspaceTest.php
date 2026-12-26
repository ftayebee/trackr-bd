<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WorkspaceTest extends TestCase
{
    public function test_create_rename_and_switch_workspaces(): void
    {
        [$user] = $this->userWithWorkspace();

        $id = $this->actingAs($user)->postJson('/api/v1/workspaces', ['name' => 'Client: Ironflue'])
            ->assertCreated()->assertJsonPath('data.role', 'owner')->json('data.id');

        $this->patchJson("/api/v1/workspaces/{$id}", ['name' => 'Ironflue'])->assertOk()->assertJsonPath('data.name', 'Ironflue');
        $this->postJson("/api/v1/workspaces/{$id}/switch")->assertOk();
        $this->assertSame($id, $user->fresh()->current_workspace_id);
        $this->getJson('/api/v1/workspaces')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_outsiders_cannot_see_a_workspace(): void
    {
        [, $workspace] = $this->userWithWorkspace();
        [$stranger] = $this->userWithWorkspace('Eve');

        $this->actingAs($stranger)->getJson("/api/v1/workspaces/{$workspace->id}")->assertForbidden();
        $this->getJson("/api/v1/workspaces/{$workspace->id}/containers")->assertForbidden();
    }

    public function test_invite_and_accept_flow(): void
    {
        Notification::fake();
        [$owner, $workspace] = $this->userWithWorkspace();

        $this->actingAs($owner)->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
            'email' => 'Dev@Example.com', 'role' => 'developer',
        ])->assertCreated()->assertJsonPath('data.email', 'dev@example.com');

        $token = null;
        Notification::assertSentTo(new AnonymousNotifiable, WorkspaceInvitationNotification::class, function ($n, $channels, $notifiable) use (&$token) {
            $token = $n->token;

            return $notifiable->routes['mail'] === 'dev@example.com';
        });

        $this->getJson("/api/v1/invitations/{$token}")->assertOk()->assertJsonPath('data.workspace.name', $workspace->name);

        // The wrong account cannot accept it.
        [$other] = $this->userWithWorkspace('Mallory');
        $this->actingAs($other)->postJson("/api/v1/invitations/{$token}/accept")->assertForbidden();

        $dev = User::factory()->create(['email' => 'dev@example.com']);
        $this->actingAs($dev)->postJson("/api/v1/invitations/{$token}/accept")->assertOk();
        $this->assertSame('developer', $dev->roleIn($workspace)->value);
        $this->assertNotNull(WorkspaceInvitation::first()->accepted_at);

        // Single use.
        $this->postJson("/api/v1/invitations/{$token}/accept")->assertNotFound();
    }

    public function test_role_permissions(): void
    {
        [$owner, $workspace] = $this->userWithWorkspace();
        $viewer = User::factory()->create();
        $developer = User::factory()->create();
        $workspace->addMember($viewer, WorkspaceRole::Viewer);
        $workspace->addMember($developer, WorkspaceRole::Developer);

        // Viewer: read only.
        $this->actingAs($viewer)->getJson("/api/v1/workspaces/{$workspace->id}/containers")->assertOk();
        $this->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'x', 'region' => 'global'])->assertForbidden();
        $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", ['email' => 'a@b.co', 'role' => 'viewer'])->assertForbidden();

        // Developer: infrastructure yes, members no.
        $this->actingAs($developer)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'x', 'region' => 'global'])->assertCreated();
        $this->patchJson("/api/v1/workspaces/{$workspace->id}/members/{$viewer->id}", ['role' => 'admin'])->assertForbidden();

        // Owner manages members, but cannot be removed.
        $this->actingAs($owner)->patchJson("/api/v1/workspaces/{$workspace->id}/members/{$viewer->id}", ['role' => 'developer'])
            ->assertOk()->assertJsonPath('data.role', 'developer');
        $this->deleteJson("/api/v1/workspaces/{$workspace->id}/members/{$owner->id}")->assertUnprocessable();
        $this->deleteJson("/api/v1/workspaces/{$workspace->id}/members/{$viewer->id}")->assertNoContent();
        $this->assertNull($viewer->roleIn($workspace));

        // Members can leave on their own.
        $this->actingAs($developer)->deleteJson("/api/v1/workspaces/{$workspace->id}/members/{$developer->id}")->assertNoContent();
    }

    public function test_workspace_with_containers_cannot_be_deleted(): void
    {
        [$owner, $workspace] = $this->userWithWorkspace();
        $this->makeContainer($workspace);

        $this->actingAs($owner)->deleteJson("/api/v1/workspaces/{$workspace->id}")->assertStatus(409);
    }

    public function test_audit_log_records_actions(): void
    {
        [$owner, $workspace] = $this->userWithWorkspace();
        $this->actingAs($owner)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'Shop', 'region' => 'global']);

        $this->getJson("/api/v1/workspaces/{$workspace->id}/audit-logs")
            ->assertOk()->assertJsonPath('data.0.action', 'container.created')->assertJsonPath('data.0.actor.id', $owner->id);
    }
}
