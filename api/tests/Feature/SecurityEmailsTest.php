<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\SecurityAlert;
use App\Notifications\VerifyEmailNotification;
use App\Support\Settings;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class SecurityEmailsTest extends TestCase
{
    private function requireVerification(bool $on = true): void
    {
        Settings::set(['signup.require_verification' => $on], $this->platformAdmin());
    }

    private function assertAlert(User $user, string $kind): void
    {
        Notification::assertSentTo($user, SecurityAlert::class, fn (SecurityAlert $n) => $n->kind === $kind);
    }

    private function assertAlertToAddress(string $address, string $kind): void
    {
        Notification::assertSentOnDemand(SecurityAlert::class, fn (SecurityAlert $n, array $channels, AnonymousNotifiable $to) => $n->kind === $kind && $to->routes['mail'] === $address);
    }

    public function test_password_reset_email_is_branded_and_links_to_frontend(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'ada@example.com']);

        $this->postJson('/auth/forgot-password', ['email' => 'ada@example.com'])->assertOk();

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $n) use ($user) {
            $mail = $n->toMail($user);

            return str_starts_with($mail->actionUrl, rtrim(config('platform.frontend_url'), '/').'/reset-password?token=')
                && str_contains($mail->actionUrl, 'email=ada%40example.com')
                && $mail->subject === 'Reset your Trackr password';
        });
    }

    public function test_changing_password_sends_alert(): void
    {
        Notification::fake();
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->actingAs($user)->putJson('/auth/user/password', [
            'current_password' => 'secret-password', 'password' => 'new-secret-password-9', 'password_confirmation' => 'new-secret-password-9',
        ])->assertOk();

        $this->assertAlert($user, 'password_changed');
    }

    public function test_password_reset_via_link_sends_alert(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'ada@example.com']);
        $token = Password::broker()->createToken($user);

        $this->postJson('/auth/reset-password', [
            'token' => $token, 'email' => 'ada@example.com', 'password' => 'new-secret-password-9', 'password_confirmation' => 'new-secret-password-9',
        ])->assertOk();

        $this->assertAlert($user, 'password_changed');
    }

    public function test_two_factor_confirm_and_disable_send_alerts(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
        $this->postJson('/auth/user/two-factor-authentication')->assertOk();
        $code = app(Google2FA::class)->getCurrentOtp(decrypt($user->fresh()->two_factor_secret));

        $this->postJson('/auth/user/confirmed-two-factor-authentication', ['code' => $code])->assertOk();
        $this->assertAlert($user, 'two_factor_enabled');

        $this->deleteJson('/auth/user/two-factor-authentication')->assertOk();
        $this->assertAlert($user, 'two_factor_disabled');
    }

    public function test_email_change_with_switch_off_stays_verified(): void
    {
        Notification::fake();
        [$user, $workspace] = $this->userWithWorkspace();
        $old = $user->email;

        $this->actingAs($user)->putJson('/auth/user/profile-information', ['name' => $user->name, 'email' => 'new@example.com'])->assertOk();

        $user->refresh();
        $this->assertSame('new@example.com', $user->email);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertAlertToAddress($old, 'email_changed');
        Notification::assertNotSentTo($user, VerifyEmailNotification::class);
        $this->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'Shop'])->assertCreated();
    }

    public function test_email_change_with_switch_on_requires_verification(): void
    {
        $this->requireVerification();
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user)->putJson('/auth/user/profile-information', ['name' => $user->name, 'email' => 'new@example.com'])->assertOk();

        $user->refresh();
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmailNotification::class);
        $this->assertAlertToAddress('old@example.com', 'email_changed');
    }

    public function test_unchanged_email_sends_nothing(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'same@example.com']);

        $this->actingAs($user)->putJson('/auth/user/profile-information', ['name' => 'Renamed', 'email' => 'same@example.com'])->assertOk();

        Notification::assertNothingSent();
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_admin_email_change_follows_the_switch(): void
    {
        Notification::fake();
        $admin = $this->platformAdmin();
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$user->id}", ['email' => 'new@example.com'])->assertOk();
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertAlertToAddress('old@example.com', 'email_changed');

        $this->requireVerification();
        $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$user->id}", ['email' => 'newer@example.com'])->assertOk();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmailNotification::class);
        $this->assertAlertToAddress('new@example.com', 'email_changed');
    }
}
