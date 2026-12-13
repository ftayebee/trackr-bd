<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\SecurityAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UsersAdminTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->platformAdmin();
        $this->actingAs($this->admin);
    }

    public function test_list_searches_name_and_email(): void
    {
        [$ada] = $this->userWithWorkspace('Ada Lovelace');
        User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@navy.example']);

        $this->getJson('/api/v1/admin/users?q=lovelace')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $ada->id)
            ->assertJsonPath('data.0.workspaces.0.role', 'owner')
            ->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'last_page', 'total']]);
        $this->getJson('/api/v1/admin/users?q=navy.example')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Grace Hopper');
        $this->getJson('/api/v1/admin/users?admin=1')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->admin->id);
    }

    public function test_update_name_and_email_validates_unique_email(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);
        User::factory()->create(['email' => 'taken@example.com']);

        $this->patchJson("/api/v1/admin/users/{$user->id}", ['email' => 'taken@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->patchJson("/api/v1/admin/users/{$user->id}", ['name' => 'New Name', 'email' => 'new@example.com'])
            ->assertOk()->assertJsonPath('data.email', 'new@example.com');

        $this->assertSame('New Name', $user->fresh()->name);
        $log = AuditLog::where('action', 'user.updated')->sole();
        $this->assertSame('admin', $log->properties['via']);
    }

    public function test_grant_and_revoke_admin_audited(): void
    {
        $user = User::factory()->create();

        $this->postJson("/api/v1/admin/users/{$user->id}/admin", ['is_admin' => true])
            ->assertOk()->assertJsonPath('data.is_admin', true);
        $this->postJson("/api/v1/admin/users/{$user->id}/admin", ['is_admin' => false])
            ->assertOk()->assertJsonPath('data.is_admin', false);

        $this->assertSame(1, AuditLog::where('action', 'user.admin_granted')->count());
        $this->assertSame(1, AuditLog::where('action', 'user.admin_revoked')->count());
    }

    public function test_cannot_remove_last_admin(): void
    {
        $this->postJson("/api/v1/admin/users/{$this->admin->id}/admin", ['is_admin' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('is_admin');

        $this->assertTrue($this->admin->fresh()->is_admin);
    }

    public function test_reset_2fa_clears_secret_and_recovery_codes(): void
    {
        $user = $this->platformAdmin('Other Admin');

        $this->postJson("/api/v1/admin/users/{$user->id}/reset-2fa")->assertOk()
            ->assertJsonPath('data.two_factor_enabled', false);

        $user->refresh();
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertSame(1, AuditLog::where('action', 'user.2fa_reset')->count());
    }

    public function test_disable_revokes_tokens_and_sessions(): void
    {
        $user = User::factory()->create();
        $user->createToken('cli');
        DB::table('sessions')->insert(['id' => 'sess-1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('sessions')->insert(['id' => 'sess-2', 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => time()]);

        $this->postJson("/api/v1/admin/users/{$user->id}/disable", [])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/users/{$user->id}/disable", ['reason' => 'Chargeback fraud'])
            ->assertOk()->assertJsonPath('data.disabled_reason', 'Chargeback fraud');

        $user->refresh();
        $this->assertNotNull($user->disabled_at);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $this->admin->id)->count());
        $this->assertSame(1, AuditLog::where('action', 'user.disabled')->count());
    }

    public function test_admin_cannot_disable_self(): void
    {
        $this->postJson("/api/v1/admin/users/{$this->admin->id}/disable", ['reason' => 'oops'])
            ->assertUnprocessable();

        $this->assertNull($this->admin->fresh()->disabled_at);
    }

    public function test_enable_clears_disabled_at(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['disabled_at' => now(), 'disabled_reason' => 'x'])->save();

        $this->postJson("/api/v1/admin/users/{$user->id}/enable")->assertOk()
            ->assertJsonPath('data.disabled_at', null);

        $this->assertNull($user->fresh()->disabled_reason);
        $this->assertSame(1, AuditLog::where('action', 'user.enabled')->count());
    }

    public function test_two_factor_reset_alerts_the_user(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $user->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

        $this->postJson("/api/v1/admin/users/{$user->id}/reset-2fa")->assertOk();

        Notification::assertSentTo($user, SecurityAlert::class, fn (SecurityAlert $n) => $n->kind === 'two_factor_disabled');
    }

    public function test_two_factor_reset_without_two_factor_sends_nothing(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson("/api/v1/admin/users/{$user->id}/reset-2fa")->assertOk();

        Notification::assertNotSentTo($user, SecurityAlert::class);
    }

    public function test_password_reset_sends_notification(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson("/api/v1/admin/users/{$user->id}/password-reset")->assertOk();

        Notification::assertSentTo($user, ResetPasswordNotification::class);
        $this->assertSame(1, AuditLog::where('action', 'user.password_reset_sent')->count());
    }

    public function test_detail_shows_user(): void
    {
        [$ada] = $this->userWithWorkspace();

        $this->getJson("/api/v1/admin/users/{$ada->id}")->assertOk()
            ->assertJsonPath('data.email', $ada->email)
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'is_admin', 'two_factor_enabled', 'disabled_at', 'disabled_reason', 'last_login_at', 'created_at', 'workspaces']]);
    }
}
