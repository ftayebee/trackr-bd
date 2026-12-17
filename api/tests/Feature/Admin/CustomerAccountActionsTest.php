<?php

namespace Tests\Feature\Admin;

use App\Enums\WorkspaceRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CustomerAccountActionsTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->platformAdmin();
    }

    public function test_resend_verification_sends_even_while_held_for_payment(): void
    {
        Notification::fake();
        [$user] = $this->userWithWorkspace();
        $user->forceFill(['email_verified_at' => null, 'intended_plan' => ['plan' => 'pro', 'interval' => 'month', 'currency' => 'BDT']])->save();

        $this->actingAs($this->admin)->postJson("/api/v1/admin/users/{$user->id}/verification-email")->assertOk();

        Notification::assertSentTo($user, VerifyEmailNotification::class);
        $this->assertTrue(AuditLog::where('action', 'user.verification_sent')->exists());
    }

    public function test_resend_verification_refused_when_verified(): void
    {
        Notification::fake();
        [$user] = $this->userWithWorkspace();
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($this->admin)->postJson("/api/v1/admin/users/{$user->id}/verification-email")->assertStatus(422);

        Notification::assertNothingSent();
    }

    public function test_mark_verified_sets_timestamp_and_fires_verified(): void
    {
        Event::fake([Verified::class]);
        [$user] = $this->userWithWorkspace();
        $user->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($this->admin)->postJson("/api/v1/admin/users/{$user->id}/verify")->assertOk();

        $this->assertNotNull($user->fresh()->email_verified_at);
        Event::assertDispatched(Verified::class);
        $this->assertTrue(AuditLog::where('action', 'user.email_verified')->exists());
    }

    public function test_customer_owner_block_carries_account_state(): void
    {
        [$user, $ws] = $this->userWithWorkspace();
        $user->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($this->admin)->getJson("/api/v1/admin/customers/{$ws->id}")->assertOk()
            ->assertJsonPath('data.owner.email_verified', false)
            ->assertJsonPath('data.owner.removable', true)
            ->assertJsonPath('data.owner.disabled', false);
        $this->getJson('/api/v1/admin/customers')->assertOk()
            ->assertJsonPath('data.0.owner.email_verified', false);
    }

    public function test_delete_with_remove_owner_frees_the_email(): void
    {
        [$user, $ws] = $this->userWithWorkspace('Arif Rahman');
        $email = $user->email;
        $user->createToken('cli');

        $this->actingAs($this->admin)->deleteJson("/api/v1/admin/customers/{$ws->id}", ['remove_owner' => true])->assertNoContent();

        $user->refresh();
        $this->assertSame("deleted-{$user->id}@deleted.invalid", $user->email);
        $this->assertSame('Deleted user', $user->name);
        $this->assertNotNull($user->disabled_at);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertTrue(AuditLog::where('action', 'user.removed')->where('subject_id', $user->id)->whereNull('workspace_id')->exists());

        Auth::forgetGuards();
        $this->postJson('/auth/register', [
            'name' => 'Arif Again',
            'email' => $email,
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
        ])->assertCreated();
    }

    public function test_remove_owner_refused_when_owner_has_another_workspace(): void
    {
        [$user, $ws] = $this->userWithWorkspace();
        $other = Workspace::create(['name' => 'Second', 'owner_id' => $user->id]);
        $other->members()->attach($user->id, ['role' => WorkspaceRole::Owner->value]);

        $this->actingAs($this->admin)->deleteJson("/api/v1/admin/customers/{$ws->id}", ['remove_owner' => true])->assertStatus(422);

        $this->assertNotSoftDeleted($ws);
        $this->assertSame($user->email, $user->fresh()->email);
    }

    public function test_remove_owner_refused_for_admin_owner(): void
    {
        [$user, $ws] = $this->userWithWorkspace();
        $user->forceFill(['is_admin' => true])->save();

        $this->actingAs($this->admin)->deleteJson("/api/v1/admin/customers/{$ws->id}", ['remove_owner' => true])->assertStatus(422);

        $this->assertNotSoftDeleted($ws);
    }

    public function test_delete_without_remove_owner_keeps_the_login(): void
    {
        [$user, $ws] = $this->userWithWorkspace();

        $this->actingAs($this->admin)->deleteJson("/api/v1/admin/customers/{$ws->id}")->assertNoContent();

        $this->assertSame($user->email, $user->fresh()->email);
        $this->assertNull($user->fresh()->disabled_at);
    }

    public function test_removed_accounts_hidden_from_users_list(): void
    {
        [$user, $ws] = $this->userWithWorkspace();
        $this->actingAs($this->admin)->deleteJson("/api/v1/admin/customers/{$ws->id}", ['remove_owner' => true])->assertNoContent();

        $ids = collect($this->getJson('/api/v1/admin/users')->assertOk()->json('data'))->pluck('id');
        $this->assertNotContains($user->id, $ids);
        $this->assertContains($this->admin->id, $ids);
    }

    public function test_email_actions_have_their_own_limit_apart_from_admin_browsing(): void
    {
        Notification::fake();
        [$user] = $this->userWithWorkspace();
        $user->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($this->admin);
        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/api/v1/admin/customers')->assertOk();
        }

        $this->postJson("/api/v1/admin/users/{$user->id}/verification-email")->assertOk();
        $this->postJson("/api/v1/admin/users/{$user->id}/password-reset")->assertOk();
    }

    public function test_admin_account_actions_stay_out_of_the_customers_own_log(): void
    {
        [$owner, $ws] = $this->userWithWorkspace('Ada Owner');
        [$member] = $this->userWithWorkspace('Bob Member');
        $ws->members()->attach($member->id, ['role' => WorkspaceRole::Admin->value]);

        $this->actingAs($this->admin)->postJson("/api/v1/admin/users/{$owner->id}/disable", ['reason' => 'chargeback fraud'])->assertOk();

        $admin = collect($this->getJson("/api/v1/admin/customers/{$ws->id}/activity")->assertOk()->json('data'))->pluck('action');
        $this->assertContains('user.disabled', $admin);

        $own = collect($this->actingAs($member)->getJson("/api/v1/workspaces/{$ws->id}/audit-logs")->assertOk()->json('data'))->pluck('action');
        $this->assertNotContains('user.disabled', $own);
    }

    public function test_users_list_says_whether_the_email_is_verified(): void
    {
        [$user] = $this->userWithWorkspace();
        $user->forceFill(['email_verified_at' => null])->save();

        $row = collect($this->actingAs($this->admin)->getJson('/api/v1/admin/users')->assertOk()->json('data'))->firstWhere('id', $user->id);
        $this->assertFalse($row['email_verified']);
        $this->getJson("/api/v1/admin/users/{$this->admin->id}")->assertJsonPath('data.email_verified', true);
    }
}
