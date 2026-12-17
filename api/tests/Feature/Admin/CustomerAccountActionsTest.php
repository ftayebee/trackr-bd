<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Auth\Events\Verified;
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
}
