<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Notifications\VerifyEmailNotification;
use App\Notifications\WelcomeNotification;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    private function requireVerification(bool $on = true): void
    {
        Settings::set(['signup.require_verification' => $on], $this->platformAdmin());
    }

    private function register(string $email = 'grace@example.com')
    {
        return $this->postJson('/auth/register', [
            'name' => 'Grace Hopper', 'email' => $email,
            'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery',
        ]);
    }

    /** The API path and query the Nuxt /verify-email page calls, taken from the emailed link. */
    private function verificationPath(User $user): string
    {
        $url = null;
        Notification::assertSentTo($user, VerifyEmailNotification::class, function ($n) use ($user, &$url) {
            $url = $n->toMail($user)->actionUrl;

            return true;
        });
        parse_str(parse_url($url, PHP_URL_QUERY), $q);

        return "/auth/email/verify/{$q['id']}/{$q['hash']}?expires={$q['expires']}&signature={$q['signature']}";
    }

    public function test_switch_is_off_by_default(): void
    {
        $this->assertFalse(Settings::get('signup.require_verification'));
    }

    public function test_signup_while_switch_off_is_verified_and_gets_welcome(): void
    {
        Notification::fake();

        $this->register()->assertCreated();

        $user = User::where('email', 'grace@example.com')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
        Notification::assertSentTo($user, WelcomeNotification::class);
        Notification::assertNotSentTo($user, VerifyEmailNotification::class);
        $this->getJson('/api/v1/me')->assertJsonPath('user.email_verified', true)->assertJsonPath('user.needs_verification', false);
    }

    public function test_signup_while_switch_on_gets_verification_email(): void
    {
        $this->requireVerification();
        Notification::fake();

        $this->register()->assertCreated();

        $user = User::where('email', 'grace@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        Notification::assertNotSentTo($user, WelcomeNotification::class);
        Notification::assertSentTo($user, VerifyEmailNotification::class, function ($n) use ($user) {
            return str_starts_with($n->toMail($user)->actionUrl, rtrim(config('platform.frontend_url'), '/').'/verify-email?id=');
        });
        $this->getJson('/api/v1/me')->assertJsonPath('user.needs_verification', true);
    }

    public function test_verification_link_verifies_and_sends_welcome(): void
    {
        $this->requireVerification();
        Notification::fake();
        $this->register()->assertCreated();
        $user = User::where('email', 'grace@example.com')->firstOrFail();

        $this->actingAs($user)->getJson($this->verificationPath($user))->assertNoContent();

        $this->assertNotNull($user->fresh()->email_verified_at);
        Notification::assertSentToTimes($user, WelcomeNotification::class, 1);
    }

    public function test_verifying_a_changed_email_sends_no_second_welcome(): void
    {
        Notification::fake();
        $this->register()->assertCreated(); // switch off: verified and welcomed now
        $user = User::where('email', 'grace@example.com')->firstOrFail();
        $this->requireVerification();

        $this->actingAs($user)->putJson('/auth/user/profile-information', ['name' => 'Grace Hopper', 'email' => 'grace.new@example.com'])->assertOk();
        $this->actingAs($user)->getJson($this->verificationPath($user->fresh()))->assertNoContent();

        $this->assertNotNull($user->fresh()->email_verified_at);
        Notification::assertSentToTimes($user, WelcomeNotification::class, 1);
    }

    public function test_verification_link_works_behind_a_tls_proxy(): void
    {
        // In production the link is signed for https://api..., while Traefik hands Laravel plain http.
        $this->requireVerification();
        Notification::fake();
        $this->register()->assertCreated();
        $user = User::where('email', 'grace@example.com')->firstOrFail();
        $path = $this->verificationPath($user);

        $this->actingAs($user)->getJson('http://api.trackr.example'.$path)->assertNoContent();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_tampered_verification_link_is_rejected(): void
    {
        $this->requireVerification();
        Notification::fake();
        $this->register()->assertCreated();
        $user = User::where('email', 'grace@example.com')->firstOrFail();
        $path = preg_replace('/signature=[0-9a-f]{4}/', 'signature=0000', $this->verificationPath($user));

        $this->actingAs($user)->getJson($path)->assertForbidden();

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_unverified_user_cannot_create_container(): void
    {
        $this->requireVerification();
        [$user, $workspace] = $this->userWithWorkspace();
        $user->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'Shop'])
            ->assertForbidden()
            ->assertJson(['message' => 'Verify your email address to create containers.', 'code' => 'email_unverified']);

        $user->markEmailAsVerified();
        $this->actingAs($user->fresh())->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'Shop'])->assertCreated();
    }

    public function test_unverified_user_can_create_containers_while_switch_off(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $user->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'Shop'])->assertCreated();
    }

    public function test_existing_containers_keep_working_for_unverified_user(): void
    {
        $this->requireVerification();
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $user->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($user)->getJson("/api/v1/containers/{$container->id}")->assertOk();
        $this->actingAs($user)->patchJson("/api/v1/containers/{$container->id}", ['name' => 'Renamed'])->assertOk();
    }

    public function test_accepting_own_invitation_marks_verified(): void
    {
        $this->requireVerification();
        Notification::fake();
        [$owner, $workspace] = $this->userWithWorkspace();
        $token = Str::random(40);
        WorkspaceInvitation::create([
            'workspace_id' => $workspace->id, 'email' => 'grace@example.com', 'role' => 'developer',
            'token_hash' => hash('sha256', $token), 'invited_by' => $owner->id, 'expires_at' => now()->addDays(7),
        ]);
        $this->register()->assertCreated();
        $grace = User::where('email', 'grace@example.com')->firstOrFail();

        $this->actingAs($grace)->postJson("/api/v1/invitations/{$token}/accept")->assertOk();

        $this->assertTrue($grace->fresh()->hasVerifiedEmail());
        Notification::assertSentTo($grace, WelcomeNotification::class);
    }

    public function test_existing_users_marked_verified_by_migration(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);

        (require database_path('migrations/2026_12_13_110000_mark_existing_users_verified.php'))->up();

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_registration_succeeds_when_mail_transport_fails(): void
    {
        $this->requireVerification();
        config([
            'queue.default' => 'database',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 1,
        ]);

        $this->register()->assertCreated();

        $this->assertGreaterThan(0, DB::table('jobs')->count());
    }
    public function test_verified_user_accepting_invitation_gets_no_second_welcome(): void
    {
        Notification::fake();
        [$owner, $workspace] = $this->userWithWorkspace();
        [$grace] = $this->userWithWorkspace('Grace Hopper');
        $token = Str::random(40);
        WorkspaceInvitation::create([
            'workspace_id' => $workspace->id, 'email' => $grace->email, 'role' => 'developer',
            'token_hash' => hash('sha256', $token), 'invited_by' => $owner->id, 'expires_at' => now()->addDays(7),
        ]);

        $this->actingAs($grace)->postJson("/api/v1/invitations/{$token}/accept")->assertOk();

        Notification::assertNotSentTo($grace, WelcomeNotification::class);
    }
}
