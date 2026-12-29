<?php

namespace Tests\Feature\FollowUps;

use App\Models\User;
use App\Support\EmailChange;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ContactFactsTest extends TestCase
{
    public function test_opening_the_dashboard_records_last_seen_at_most_every_five_minutes(): void
    {
        [$user] = $this->userWithWorkspace();
        $this->actingAs($user);

        $this->getJson('/api/v1/me')->assertOk();
        $first = $user->fresh()->last_seen_at;
        $this->assertNotNull($first);

        $this->travel(2)->minutes();
        $this->getJson('/api/v1/me')->assertOk();
        $this->assertTrue($first->eq($user->fresh()->last_seen_at));

        $this->travel(6)->minutes();
        $this->getJson('/api/v1/me')->assertOk();
        $this->assertTrue($user->fresh()->last_seen_at->gt($first));
    }

    public function test_preferences_set_and_clear_the_consent_dates(): void
    {
        [$user] = $this->userWithWorkspace();
        $this->actingAs($user);

        $this->patchJson('/api/v1/me/preferences', ['marketing_opt_in' => true, 'sms_opt_in' => true, 'locale' => 'en'])
            ->assertOk()
            ->assertJsonPath('user.marketing_opt_in', true)
            ->assertJsonPath('user.sms_opt_in', true)
            ->assertJsonPath('user.locale', 'en')
            ->assertJsonPath('user.unsubscribed', false);
        $this->assertNotNull($user->fresh()->marketing_opt_in_at);
        $this->assertNotNull($user->fresh()->sms_opt_in_at);

        $this->patchJson('/api/v1/me/preferences', ['marketing_opt_in' => false, 'unsubscribed' => true])
            ->assertOk()
            ->assertJsonPath('user.marketing_opt_in', false)
            ->assertJsonPath('user.sms_opt_in', true)
            ->assertJsonPath('user.unsubscribed', true);
        $this->assertNull($user->fresh()->marketing_opt_in_at);

        $this->patchJson('/api/v1/me/preferences', ['locale' => 'fr'])->assertUnprocessable();
    }

    public function test_preferences_need_a_signed_in_user(): void
    {
        $this->patchJson('/api/v1/me/preferences', ['locale' => 'en'])->assertUnauthorized();
    }

    public function test_language_defaults_to_bangla(): void
    {
        $user = User::factory()->create();

        $this->assertSame('bn', $user->followUpLocale());
        $this->assertSame('en', $user->forceFill(['locale' => 'en'])->followUpLocale());
    }

    public function test_sms_needs_a_confirmed_number_and_the_box(): void
    {
        $user = User::factory()->create();
        $this->assertFalse($user->canReceiveSms());

        $user->forceFill(['phone' => '+8801712345678', 'phone_verified_at' => now()]);
        $this->assertFalse($user->canReceiveSms());

        $user->forceFill(['sms_opt_in_at' => now()]);
        $this->assertTrue($user->canReceiveSms());
    }

    public function test_changing_the_email_clears_the_bounce(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $user->forceFill(['email_bounced_at' => now()])->save();

        EmailChange::apply($user, 'new@example.com');

        $this->assertNull($user->fresh()->email_bounced_at);
    }
}
