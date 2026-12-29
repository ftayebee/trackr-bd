<?php

namespace Tests\Feature\FollowUps;

use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\SpySms;
use Tests\TestCase;

class SignupConsentTest extends TestCase
{
    private SpySms $sms;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->sms = new SpySms;
        $this->app->instance(SmsSender::class, $this->sms);
    }

    private function register(array $extra = []): TestResponse
    {
        return $this->postJson('/auth/register', [
            'name' => 'Grace Hopper', 'email' => 'grace@example.com',
            'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery',
        ] + $extra);
    }

    private function grace(): User
    {
        return User::where('email', 'grace@example.com')->firstOrFail();
    }

    public function test_boxes_are_off_unless_ticked(): void
    {
        $this->register()->assertCreated();

        $this->assertNull($this->grace()->marketing_opt_in_at);
        $this->assertNull($this->grace()->sms_opt_in_at);
        $this->assertCount(0, $this->sms->sent);
    }

    public function test_ticked_boxes_are_saved_with_their_date(): void
    {
        $this->register(['marketing_opt_in' => true, 'sms_opt_in' => true])->assertCreated();

        $this->assertNotNull($this->grace()->marketing_opt_in_at);
        $this->assertNotNull($this->grace()->sms_opt_in_at);
        $this->getJson('/api/v1/me')->assertJsonPath('user.marketing_opt_in', true)->assertJsonPath('user.sms_opt_in', true);
    }

    public function test_a_number_given_at_signup_waits_for_its_code(): void
    {
        $this->register(['phone' => '01712-345678', 'sms_opt_in' => true])->assertCreated();

        $this->assertNull($this->grace()->phone);
        $this->assertDatabaseHas('phone_verifications', ['user_id' => $this->grace()->id, 'phone' => '+8801712345678']);
        $this->assertCount(1, $this->sms->sent);

        $this->postJson('/api/v1/me/phone/confirm', ['code' => $this->sms->lastCode()])->assertOk();
        $this->assertTrue($this->grace()->canReceiveSms());
    }

    public function test_a_bad_number_stops_signup(): void
    {
        $this->register(['phone' => '12345'])->assertUnprocessable()->assertJsonValidationErrors('phone');

        $this->assertDatabaseMissing('users', ['email' => 'grace@example.com']);
    }

    public function test_an_sms_failure_does_not_stop_signup(): void
    {
        $this->sms->fail = true;

        $this->register(['phone' => '01712345678'])->assertCreated();

        $this->assertNull($this->grace()->phone);
        $this->assertDatabaseCount('phone_verifications', 0);
    }
}
