<?php

namespace Tests\Feature\FollowUps;

use App\Models\User;
use App\Notifications\FollowUpMail;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsFlowSender;
use App\Services\Sms\SmsSender;
use App\Support\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The Resend and SMS keys are typed in Admin → Settings, not in the server's env file. */
class FollowUpKeysTest extends TestCase
{
    private const RESEND = 're_test_key_1234abcd';

    private const SMS = 'sk_test_key_9876wxyz';

    private function mailerOfAFollowUp(): ?string
    {
        $user = User::factory()->create();

        return (new FollowUpMail($user, 'unverified_1', ['url' => 'https://trackr.test/app']))->toMail($user)->mailer;
    }

    public function test_keys_saved_in_the_admin_panel_are_stored_encrypted_and_never_returned(): void
    {
        $response = $this->actingAs($this->platformAdmin())->patchJson('/api/v1/admin/settings', ['followups' => [
            'resend_api_key' => self::RESEND, 'resend_webhook_secret' => 'whsec_dGVzdC1zZWNyZXQ=', 'sms_api_key' => self::SMS, 'sms_daily_codes' => 50,
        ]])->assertOk()
            ->assertJsonPath('data.followups.resend_api_key', ['set' => true, 'hint' => 'abcd'])
            ->assertJsonPath('data.followups.resend_webhook_secret.set', true)
            ->assertJsonPath('data.followups.sms_api_key', ['set' => true, 'hint' => 'wxyz'])
            ->assertJsonPath('data.followups.sms_daily_codes', 50);

        $this->assertStringNotContainsString(self::RESEND, $response->getContent());
        $this->assertStringNotContainsString(self::SMS, $response->getContent());
        $stored = DB::table('settings')->where('key', 'like', 'followups.%')->pluck('value')->implode(' ');
        $this->assertStringNotContainsString(self::RESEND, $stored);
        $this->assertStringNotContainsString(self::SMS, $stored);
    }

    public function test_the_sms_key_from_the_admin_panel_sends_sms(): void
    {
        Http::fake(['smsflow.bd/*' => Http::response(['ok' => true])]);
        $this->actingAs($this->platformAdmin())->patchJson('/api/v1/admin/settings', ['followups' => ['sms_api_key' => self::SMS]])->assertOk();

        $sender = app(SmsSender::class);
        $this->assertInstanceOf(SmsFlowSender::class, $sender);
        $sender->send('+8801712345678', 'Hi', 'k-1');

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer '.self::SMS));
    }

    public function test_the_resend_key_from_the_admin_panel_routes_follow_ups_through_resend(): void
    {
        $this->assertNull($this->mailerOfAFollowUp());

        $this->actingAs($this->platformAdmin())->patchJson('/api/v1/admin/settings', ['followups' => ['resend_api_key' => self::RESEND]])->assertOk();

        $this->assertSame('followups', $this->mailerOfAFollowUp());
        $this->assertSame(
            ['smtp.resend.com', 465, 'resend', self::RESEND, 'smtps'],
            array_map(fn (string $key) => config("mail.mailers.followups.{$key}"), ['host', 'port', 'username', 'password', 'scheme']),
        );
    }

    public function test_removing_the_resend_key_sends_follow_ups_through_the_normal_mailer_again(): void
    {
        $this->actingAs($this->platformAdmin());
        $this->patchJson('/api/v1/admin/settings', ['followups' => ['resend_api_key' => self::RESEND]])->assertOk();

        $this->patchJson('/api/v1/admin/settings', ['followups' => ['resend_api_key' => ['clear' => true]]])->assertOk()
            ->assertJsonPath('data.followups.resend_api_key', ['set' => false, 'hint' => '']);

        $this->assertNull($this->mailerOfAFollowUp());
        $this->assertNull(config('mail.mailers.followups.password'));
    }

    public function test_a_key_in_the_server_config_alone_is_not_used(): void
    {
        config(['services.smsflow.key' => 'sk_from_env', 'services.resend.webhook_secret' => 'whsec_ZnJvbS1lbnY=']);
        Settings::applyRuntimeConfig();

        $this->assertInstanceOf(LogSmsSender::class, app(SmsSender::class));
        $this->assertNull($this->mailerOfAFollowUp());
    }

    public function test_the_admin_panel_shows_the_address_to_give_resend(): void
    {
        $this->actingAs($this->platformAdmin())->getJson('/api/v1/admin/settings')->assertOk()
            ->assertJsonPath('data.followups.webhook_url', route('resend.webhook'));

        $this->assertStringEndsWith('/resend/webhook', route('resend.webhook'));
    }

    public function test_the_daily_code_limit_must_be_a_sensible_number(): void
    {
        $this->actingAs($this->platformAdmin());

        $this->patchJson('/api/v1/admin/settings', ['followups' => ['sms_daily_codes' => 0]])->assertUnprocessable();
        $this->getJson('/api/v1/admin/settings')->assertJsonPath('data.followups.sms_daily_codes', 300);
    }
}
