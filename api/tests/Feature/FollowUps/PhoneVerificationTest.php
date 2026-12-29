<?php

namespace Tests\Feature\FollowUps;

use App\Models\User;
use App\Services\PhoneVerifier;
use App\Services\Sms\SmsSender;
use App\Support\Settings;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Tests\Support\SpySms;
use Tests\TestCase;

class PhoneVerificationTest extends TestCase
{
    private SpySms $sms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sms = new SpySms;
        $this->app->instance(SmsSender::class, $this->sms);
    }

    private function signIn(): User
    {
        [$user] = $this->userWithWorkspace();
        $this->actingAs($user);

        return $user;
    }

    public function test_a_confirmed_code_saves_the_number(): void
    {
        $user = $this->signIn();

        $this->postJson('/api/v1/me/phone', ['phone' => '01712345678'])
            ->assertStatus(202)
            ->assertJsonPath('data.phone_pending', '+8801712345678');
        $this->assertNull($user->fresh()->phone);
        $this->assertCount(1, $this->sms->sent);
        $this->assertSame('+8801712345678', $this->sms->sent[0]['to']);
        $this->assertSame("phone-check-{$user->id}-1", $this->sms->sent[0]['key']);
        $this->getJson('/api/v1/me')->assertJsonPath('user.phone', null)->assertJsonPath('user.phone_pending', '+8801712345678');

        $this->postJson('/api/v1/me/phone/confirm', ['code' => $this->sms->lastCode()])
            ->assertOk()
            ->assertJsonPath('user.phone', '+8801712345678')
            ->assertJsonPath('user.phone_pending', null);
        $this->assertNotNull($user->fresh()->phone_verified_at);
        $this->assertDatabaseCount('phone_verifications', 0);
    }

    public function test_the_code_is_not_stored_in_plain_text(): void
    {
        $this->signIn();
        $this->postJson('/api/v1/me/phone', ['phone' => '01712345678'])->assertStatus(202);

        $this->assertNotSame($this->sms->lastCode(), DB::table('phone_verifications')->value('code_hash'));
    }

    public function test_a_wrong_code_does_not_save_and_five_wrong_codes_cancel_it(): void
    {
        $user = $this->signIn();
        $this->postJson('/api/v1/me/phone', ['phone' => '01712345678'])->assertStatus(202);
        $right = $this->sms->lastCode();
        $wrong = $right === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/me/phone/confirm', ['code' => $wrong])->assertUnprocessable();
        }

        $this->assertDatabaseCount('phone_verifications', 0);
        $this->postJson('/api/v1/me/phone/confirm', ['code' => $right])->assertUnprocessable();
        $this->assertNull($user->fresh()->phone);
    }

    public function test_an_expired_code_is_refused(): void
    {
        $user = $this->signIn();
        $this->postJson('/api/v1/me/phone', ['phone' => '01712345678'])->assertStatus(202);

        $this->travel(11)->minutes();

        $this->postJson('/api/v1/me/phone/confirm', ['code' => $this->sms->lastCode()])->assertUnprocessable();
        $this->assertNull($user->fresh()->phone);
    }

    public function test_a_second_request_within_a_minute_is_blocked(): void
    {
        $this->signIn();
        $this->postJson('/api/v1/me/phone', ['phone' => '01712345678'])->assertStatus(202);

        $this->postJson('/api/v1/me/phone', ['phone' => '01712345678'])->assertStatus(429);
        $this->assertCount(1, $this->sms->sent);

        $this->travel(61)->seconds();
        $this->postJson('/api/v1/me/phone', ['phone' => '01712345678'])->assertStatus(202);
        $this->assertCount(2, $this->sms->sent);
    }

    public function test_a_user_gets_at_most_five_codes_a_day(): void
    {
        $this->signIn();
        foreach (['01712345671', '01712345672', '01712345673', '01712345674', '01712345675'] as $number) {
            $this->postJson('/api/v1/me/phone', ['phone' => $number])->assertStatus(202);
            $this->travel(61)->seconds();
        }

        $this->postJson('/api/v1/me/phone', ['phone' => '01712345676'])->assertStatus(429);
        $this->assertCount(5, $this->sms->sent);
    }

    public function test_a_number_gets_at_most_three_codes_a_day(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->signIn();
            $this->postJson('/api/v1/me/phone', ['phone' => '01712345678'])->assertStatus(202);
        }

        $this->signIn();
        $this->postJson('/api/v1/me/phone', ['phone' => '01712345678'])->assertStatus(429);
        $this->assertCount(3, $this->sms->sent);
    }

    public function test_a_bad_number_is_refused_without_sending(): void
    {
        $this->signIn();

        $this->postJson('/api/v1/me/phone', ['phone' => '+14155550100'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertCount(0, $this->sms->sent);
    }

    public function test_a_number_confirmed_elsewhere_is_refused(): void
    {
        User::factory()->create()->forceFill(['phone' => '+8801712345678', 'phone_verified_at' => now()])->save();
        $this->signIn();

        $this->postJson('/api/v1/me/phone', ['phone' => '01712345678'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertCount(0, $this->sms->sent);
    }

    public function test_a_provider_failure_is_reported_and_leaves_nothing_pending(): void
    {
        $this->signIn();
        $this->sms->fail = true;

        $this->postJson('/api/v1/me/phone', ['phone' => '01712345678'])->assertStatus(503);
        $this->assertDatabaseCount('phone_verifications', 0);
    }

    public function test_removing_the_number_clears_it(): void
    {
        $user = $this->signIn();
        $user->forceFill(['phone' => '+8801712345678', 'phone_verified_at' => now()])->save();
        $this->postJson('/api/v1/me/phone', ['phone' => '01812345678'])->assertStatus(202);

        $this->deleteJson('/api/v1/me/phone')->assertOk()->assertJsonPath('user.phone', null)->assertJsonPath('user.phone_pending', null);

        $this->assertNull($user->fresh()->phone);
        $this->assertNull($user->fresh()->phone_verified_at);
        $this->assertDatabaseCount('phone_verifications', 0);
    }

    public function test_the_platform_sends_only_so_many_codes_a_day(): void
    {
        Settings::put('followups.sms_daily_codes', 2);
        $sms = new SpySms;
        $this->app->instance(SmsSender::class, $sms);
        $verifier = app(PhoneVerifier::class);
        $people = [User::factory()->create(), User::factory()->create(), User::factory()->create()];

        $verifier->request($people[0], '01711111111', '10.0.0.1');
        $verifier->request($people[1], '01722222222', '10.0.0.2');
        try {
            $verifier->request($people[2], '01733333333', '10.0.0.3');
            $this->fail('The third code of the day was sent.');
        } catch (ThrottleRequestsException) {
            $this->assertCount(2, $sms->sent);
        }
    }
}
