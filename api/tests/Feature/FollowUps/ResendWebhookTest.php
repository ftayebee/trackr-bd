<?php

namespace Tests\Feature\FollowUps;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ResendWebhookTest extends TestCase
{
    private const SECRET = 'whsec_plJ3nmyCDGBKInavdOK15jsl';

    protected function setUp(): void
    {
        parent::setUp();
        Settings::put('followups.resend_webhook_secret', self::SECRET);
    }

    private function rahim(): User
    {
        return User::factory()->create(['email' => 'rahim@example.com']);
    }

    /** Send a payload signed the way Resend (Svix) signs it. */
    private function signed(array $payload, ?int $timestamp = null, ?string $signature = null): TestResponse
    {
        $body = json_encode($payload);
        $id = 'msg_test123';
        $timestamp ??= now()->timestamp;
        $key = base64_decode(substr(self::SECRET, strlen('whsec_')));
        $signature ??= 'v1,'.base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$body}", $key, true));

        return $this->call('POST', '/resend/webhook', [], [], [], [
            'HTTP_SVIX_ID' => $id, 'HTTP_SVIX_TIMESTAMP' => (string) $timestamp, 'HTTP_SVIX_SIGNATURE' => $signature,
            'CONTENT_TYPE' => 'application/json',
        ], $body);
    }

    private function bounce(string $to, ?string $type = 'Permanent'): array
    {
        return ['type' => 'email.bounced', 'created_at' => now()->toIso8601String(), 'data' => [
            'email_id' => '56761188-7520-42d8-8898-ff6fc54ce618', 'to' => [$to], 'subject' => 'Hi',
        ] + ($type ? ['bounce' => ['type' => $type, 'subType' => 'Suppressed', 'message' => 'No such mailbox']] : [])];
    }

    public function test_it_accepts_the_example_from_the_signing_documentation(): void
    {
        // Published by Svix, whose scheme Resend uses: this exact body, id and time give this signature.
        Carbon::setTestNow(Carbon::createFromTimestamp(1731705121));

        $this->call('POST', '/resend/webhook', [], [], [], [
            'HTTP_SVIX_ID' => 'msg_loFOjxBNrRLzqYUf', 'HTTP_SVIX_TIMESTAMP' => '1731705121',
            'HTTP_SVIX_SIGNATURE' => 'v1,rAvfW3dJ/X/qxhsaXPOyyCGmRKsaKWcsNccKXlIktD0=',
            'CONTENT_TYPE' => 'application/json',
        ], '{"event_type":"ping","data":{"success":true}}')->assertOk();
    }

    public function test_a_permanent_bounce_marks_the_address(): void
    {
        $user = $this->rahim();
        $other = User::factory()->create();

        $this->signed($this->bounce('RAHIM@example.com'))->assertOk();

        $this->assertNotNull($user->fresh()->email_bounced_at);
        $this->assertNull($other->fresh()->email_bounced_at);
        $this->assertNull($user->fresh()->unsubscribed_at);
    }

    public function test_a_bounce_without_a_type_counts_as_permanent(): void
    {
        $user = $this->rahim();

        $this->signed($this->bounce('rahim@example.com', null))->assertOk();

        $this->assertNotNull($user->fresh()->email_bounced_at);
    }

    public function test_a_temporary_bounce_is_ignored(): void
    {
        $user = $this->rahim();

        $this->signed($this->bounce('rahim@example.com', 'Temporary'))->assertOk();
        $this->signed($this->bounce('rahim@example.com', 'Transient'))->assertOk();

        $this->assertNull($user->fresh()->email_bounced_at);
    }

    public function test_a_complaint_unsubscribes(): void
    {
        $user = $this->rahim();

        $this->signed(['type' => 'email.complained', 'data' => ['to' => ['rahim@example.com']]])->assertOk();

        $this->assertNotNull($user->fresh()->unsubscribed_at);
        $this->assertNull($user->fresh()->email_bounced_at);
    }

    public function test_other_events_and_unknown_addresses_change_nothing(): void
    {
        $user = $this->rahim();

        $this->signed(['type' => 'email.delivered', 'data' => ['to' => ['rahim@example.com']]])->assertOk();
        $this->signed($this->bounce('nobody@example.com'))->assertOk();

        $this->assertNull($user->fresh()->email_bounced_at);
        $this->assertNull($user->fresh()->unsubscribed_at);
    }

    public function test_one_matching_signature_among_several_is_enough(): void
    {
        $user = $this->rahim();
        $payload = $this->bounce('rahim@example.com');
        $timestamp = now()->timestamp;
        $key = base64_decode(substr(self::SECRET, strlen('whsec_')));
        $good = base64_encode(hash_hmac('sha256', 'msg_test123.'.$timestamp.'.'.json_encode($payload), $key, true));

        $this->signed($payload, $timestamp, "v1,bm90IHRoZSBvbmU= v1,{$good}")->assertOk();

        $this->assertNotNull($user->fresh()->email_bounced_at);
    }

    public function test_a_bad_signature_is_refused(): void
    {
        $user = $this->rahim();

        $this->signed($this->bounce('rahim@example.com'), null, 'v1,bm90IHRoZSBvbmU=')->assertUnauthorized();
        $this->postJson('/resend/webhook', $this->bounce('rahim@example.com'))->assertUnauthorized();

        $this->assertNull($user->fresh()->email_bounced_at);
    }

    public function test_an_old_timestamp_is_refused(): void
    {
        $user = $this->rahim();

        $this->signed($this->bounce('rahim@example.com'), now()->subMinutes(10)->timestamp)->assertUnauthorized();

        $this->assertNull($user->fresh()->email_bounced_at);
    }

    public function test_without_a_secret_everything_is_refused(): void
    {
        $user = $this->rahim();
        Settings::put('followups.resend_webhook_secret', '');

        $this->signed($this->bounce('rahim@example.com'))->assertUnauthorized();

        $this->assertNull($user->fresh()->email_bounced_at);
    }
}
