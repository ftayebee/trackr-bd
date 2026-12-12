<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\AdminAudit;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/v1/admin/ping')->assertUnauthorized();
    }

    public function test_non_admin_gets_403_not_admin(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/admin/ping')->assertForbidden()->assertJsonPath('error', 'not_admin');
    }

    public function test_admin_without_2fa_gets_403_two_factor_required(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true])->save();

        $this->actingAs($user)
            ->getJson('/api/v1/admin/ping')->assertForbidden()->assertJsonPath('error', 'two_factor_required');
    }

    public function test_admin_with_2fa_gets_ok(): void
    {
        $this->actingAs($this->platformAdmin())
            ->getJson('/api/v1/admin/ping')->assertOk()->assertExactJson(['ok' => true]);
    }

    public function test_disabled_user_cannot_sign_in(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'secret-password']);
        $user->forceFill(['disabled_at' => now(), 'disabled_reason' => 'Fraud'])->save();

        $this->postJson('/auth/login', ['email' => 'ada@example.com', 'password' => 'secret-password'])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'This account is disabled.');
        $this->assertGuest('web');
    }

    public function test_login_sets_last_login_at(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'secret-password']);
        $this->assertNull($user->last_login_at);

        $this->postJson('/auth/login', ['email' => 'ada@example.com', 'password' => 'secret-password'])->assertOk();

        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_admin_audit_marks_via_admin(): void
    {
        $admin = $this->platformAdmin();
        $this->actingAs($admin);
        $target = User::factory()->create();

        $log = AdminAudit::record('user.updated', $target, null, ['field' => 'name']);

        $this->assertSame(['field' => 'name', 'via' => 'admin'], $log->properties);
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame(1, AuditLog::where('action', 'user.updated')->count());
    }
}
