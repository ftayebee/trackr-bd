<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Fixes after the December 2026 audit of sign-up email: confirmation emails often sit unseen for a day (spam
 * folder, late delivery), so the link lasts days instead of an hour, and an admin cannot send the same person
 * a burst of identical emails.
 */
class SignupConfirmationFixesTest extends TestCase
{
    private function unverified(string $name = 'Grace Hopper'): User
    {
        [$user] = $this->userWithWorkspace($name);
        $user->forceFill(['email_verified_at' => null])->save();

        return $user->fresh();
    }

    /** The API path and query the /verify-email page calls, taken from the emailed link. */
    private function verificationPath(User $user): string
    {
        parse_str(parse_url((new VerifyEmailNotification)->toMail($user)->actionUrl, PHP_URL_QUERY), $q);

        return "/auth/email/verify/{$q['id']}/{$q['hash']}?expires={$q['expires']}&signature={$q['signature']}";
    }

    private function resend(User $user)
    {
        return $this->actingAs($this->platformAdmin())->postJson("/api/v1/admin/users/{$user->id}/verification-email");
    }

    public function test_the_confirmation_link_lasts_three_days_and_the_email_says_so(): void
    {
        $this->assertSame(72, Settings::get('signup.verify_link_hours'));
        $user = $this->unverified();

        $mail = (new VerifyEmailNotification)->toMail($user);

        parse_str(parse_url($mail->actionUrl, PHP_URL_QUERY), $query);
        $this->assertSame(now()->addDays(3)->timestamp, (int) $query['expires']);
        $this->assertContains('The link works for 3 days.', $mail->outroLines);
    }

    public function test_a_link_opened_two_days_later_still_confirms_and_one_opened_after_four_days_does_not(): void
    {
        Settings::set(['signup.require_verification' => true], $this->platformAdmin());
        Notification::fake();
        $late = $this->unverified();
        $tooLate = $this->unverified('Barbara Liskov');
        [$latePath, $tooLatePath] = [$this->verificationPath($late), $this->verificationPath($tooLate)];

        $this->travel(2)->days();
        $this->actingAs($late)->getJson($latePath)->assertNoContent();
        $this->assertTrue($late->fresh()->hasVerifiedEmail());

        $this->travel(2)->days();
        $this->actingAs($tooLate)->getJson($tooLatePath)->assertForbidden();
        $this->assertFalse($tooLate->fresh()->hasVerifiedEmail());
    }

    public function test_the_link_lifetime_is_set_in_the_admin_panel(): void
    {
        $admin = $this->platformAdmin();
        $this->actingAs($admin)->getJson('/api/v1/admin/settings')->assertOk()->assertJsonPath('data.signup.verify_link_hours', 72);

        $this->actingAs($admin)->patchJson('/api/v1/admin/settings', ['signup' => ['verify_link_hours' => 24]])->assertOk()
            ->assertJsonPath('data.signup.verify_link_hours', 24);
        $mail = (new VerifyEmailNotification)->toMail($this->unverified());
        parse_str(parse_url($mail->actionUrl, PHP_URL_QUERY), $query);
        $this->assertSame(now()->addDay()->timestamp, (int) $query['expires']);
        $this->assertContains('The link works for 1 day.', $mail->outroLines);

        Settings::set(['signup.verify_link_hours' => 36], $admin);
        $this->assertContains('The link works for 36 hours.', (new VerifyEmailNotification)->toMail($this->unverified('Ada Lovelace'))->outroLines);

        foreach ([0, 169, 'soon'] as $bad) {
            $this->actingAs($admin)->patchJson('/api/v1/admin/settings', ['signup' => ['verify_link_hours' => $bad]])
                ->assertStatus(422)->assertJsonValidationErrors('signup.verify_link_hours');
        }
        $this->assertSame(36, Settings::get('signup.verify_link_hours'));
    }

    public function test_an_admin_cannot_send_the_same_person_a_second_confirmation_email_within_five_minutes(): void
    {
        Notification::fake();
        $user = $this->unverified();
        $other = $this->unverified('Barbara Liskov');

        $this->resend($user)->assertOk();
        $this->travel(4)->minutes();
        $this->resend($user)->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'A verification email went to this address 4 minutes ago. You can send another in 1 minute.');
        // Someone else is not held back.
        $this->resend($other)->assertOk();

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
        Notification::assertSentToTimes($other, VerifyEmailNotification::class, 1);
        $this->assertSame(2, AuditLog::where('action', 'user.verification_sent')->count());
    }

    public function test_an_admin_can_send_again_once_five_minutes_have_passed(): void
    {
        Notification::fake();
        $user = $this->unverified();

        $this->resend($user)->assertOk();
        $this->travel(5)->minutes();
        $this->travel(1)->seconds();
        $this->resend($user)->assertOk();

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 2);
    }
}
