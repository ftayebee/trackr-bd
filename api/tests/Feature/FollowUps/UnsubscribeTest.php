<?php

namespace Tests\Feature\FollowUps;

use App\Models\User;
use App\Support\UnsubscribeToken;
use Tests\TestCase;

class UnsubscribeTest extends TestCase
{
    private function rahim(): User
    {
        return User::factory()->create(['email' => 'rahim@example.com']);
    }

    private function path(User $user): string
    {
        return '/api/v1/unsubscribe?t='.urlencode(UnsubscribeToken::for($user));
    }

    public function test_the_link_in_an_email_points_at_the_site_and_never_expires(): void
    {
        $user = $this->rahim();
        $url = $user->unsubscribeUrl();

        $this->assertStringStartsWith(rtrim(config('platform.frontend_url'), '/').'/unsubscribe?t=', $url);
        $this->travel(5)->years();
        $this->assertTrue($user->is(UnsubscribeToken::user(UnsubscribeToken::for($user))));
        $this->assertSame($url, $user->unsubscribeUrl());
    }

    public function test_opening_the_link_changes_nothing(): void
    {
        $user = $this->rahim();

        $this->getJson($this->path($user))
            ->assertOk()
            ->assertJsonPath('data.email', 'r***@example.com')
            ->assertJsonPath('data.unsubscribed', false)
            ->assertJsonPath('data.sms', false);

        $this->assertNull($user->fresh()->unsubscribed_at);
    }

    public function test_a_plain_post_unsubscribes_while_signed_out(): void
    {
        $user = $this->rahim();

        // What Gmail's own unsubscribe button sends: a form post with no session and no JSON.
        $this->post($this->path($user), ['List-Unsubscribe' => 'One-Click'])->assertOk();

        $this->assertGuest();
        $this->assertNotNull($user->fresh()->unsubscribed_at);
    }

    public function test_unsubscribing_twice_keeps_the_first_date(): void
    {
        $user = $this->rahim();
        $this->postJson($this->path($user))->assertOk()->assertJsonPath('data.unsubscribed', true);
        $first = $user->fresh()->unsubscribed_at;

        $this->travel(3)->days();
        $this->postJson($this->path($user))->assertOk();

        $this->assertTrue($first->eq($user->fresh()->unsubscribed_at));
    }

    public function test_sms_can_be_turned_off_too(): void
    {
        $user = $this->rahim();
        $user->forceFill(['phone' => '+8801712345678', 'phone_verified_at' => now(), 'sms_opt_in_at' => now()])->save();
        $this->getJson($this->path($user))->assertJsonPath('data.sms', true);

        $this->postJson($this->path($user))->assertOk()->assertJsonPath('data.sms', true);
        $this->assertNotNull($user->fresh()->sms_opt_in_at);

        $this->postJson($this->path($user), ['sms' => false])->assertOk()->assertJsonPath('data.sms', false);
        $this->assertNull($user->fresh()->sms_opt_in_at);
    }

    public function test_a_changed_token_is_refused(): void
    {
        $user = $this->rahim();
        $token = UnsubscribeToken::for($user);
        $last = substr($token, -1);
        $changed = substr($token, 0, -1).($last === 'A' ? 'B' : 'A');

        foreach ([$changed, 'nonsense', '', 'a.b.c'] as $bad) {
            $this->getJson('/api/v1/unsubscribe?t='.urlencode($bad))->assertNotFound();
            $this->postJson('/api/v1/unsubscribe?t='.urlencode($bad))->assertNotFound();
        }
        $this->assertNull($user->fresh()->unsubscribed_at);
    }

    public function test_the_token_of_one_user_never_resolves_another(): void
    {
        $rahim = $this->rahim();
        $karim = User::factory()->create();
        [$id] = explode('.', UnsubscribeToken::for($karim));
        [, $signature] = explode('.', UnsubscribeToken::for($rahim));

        $this->assertNull(UnsubscribeToken::user("{$id}.{$signature}"));
        $this->postJson('/api/v1/unsubscribe?t='.urlencode("{$id}.{$signature}"))->assertNotFound();
        $this->assertNull($karim->fresh()->unsubscribed_at);
    }

    public function test_a_deleted_user_s_link_is_not_found(): void
    {
        $user = $this->rahim();
        $token = UnsubscribeToken::for($user);
        $user->delete();

        $this->getJson('/api/v1/unsubscribe?t='.urlencode($token))->assertNotFound();
    }
}
