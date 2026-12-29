<?php

namespace Tests\Feature\FollowUps;

use App\Models\User;
use App\Notifications\FollowUpMail;
use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRule;
use App\Services\FollowUps\FollowUpRunner;
use App\Services\Sms\SmsSender;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Support\SpySms;
use Tests\TestCase;

class FollowUpRunnerTest extends TestCase
{
    private SpySms $sms;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->sms = new SpySms;
        // Noon in Dhaka: SMS that can wait are held back at night.
        $this->travelTo(Carbon::parse('2027-03-15 06:00:00', 'UTC'));
    }

    private function switchOn(bool $testMode = false, array $extra = []): void
    {
        Settings::set(['followups.enabled' => true, 'followups.test_mode' => $testMode] + $extra, $this->platformAdmin());
    }

    private function owner(array $attributes = []): User
    {
        [$user] = $this->userWithWorkspace();
        $user->forceFill($attributes)->save();

        return $user->fresh();
    }

    private function withPhone(): array
    {
        return ['phone' => '+8801712345678', 'phone_verified_at' => now(), 'sms_opt_in_at' => now()];
    }

    /** A runner whose only rule yields exactly these items. */
    private function runner(Due ...$dues): FollowUpRunner
    {
        $rule = new class($dues) implements FollowUpRule
        {
            public function __construct(private array $dues) {}

            public function due(CarbonInterface $now): iterable
            {
                return $this->dues;
            }
        };

        return new FollowUpRunner($this->sms, [$rule]);
    }

    private function outcomes(array $rows): array
    {
        return array_column($rows, 'outcome');
    }

    public function test_nothing_runs_while_the_switch_is_off(): void
    {
        $user = $this->owner();

        $this->assertSame([], $this->runner(new Due($user, 'unverified_1'))->run());

        Notification::assertNothingSent();
        $this->assertDatabaseCount('followup_sends', 0);
    }

    public function test_a_due_message_is_sent_once(): void
    {
        $this->switchOn();
        $user = $this->owner();
        $runner = $this->runner(new Due($user, 'unverified_1', params: ['url' => 'https://x.test/app']));

        $this->assertSame(['sent'], $this->outcomes($runner->run()));
        $this->assertSame(['already sent'], $this->outcomes($runner->run()));

        Notification::assertSentToTimes($user, FollowUpMail::class, 1);
        Notification::assertSentTo($user, FollowUpMail::class, fn (FollowUpMail $mail) => $mail->key === 'unverified_1' && $mail->params['url'] === 'https://x.test/app');
        $this->assertDatabaseHas('followup_sends', ['user_id' => $user->id, 'key' => 'unverified_1', 'scope' => '', 'channel' => 'email', 'test' => false]);
    }

    public function test_an_owner_of_two_workspaces_gets_an_account_message_once(): void
    {
        $this->switchOn();
        $user = $this->owner();

        // The same person reached through each of their workspaces in one run.
        $rows = $this->runner(new Due($user, 'no_container_1'), new Due($user, 'no_container_1'))->run();

        $this->assertSame(['sent', 'already sent'], $this->outcomes($rows));
        Notification::assertSentToTimes($user, FollowUpMail::class, 1);
    }

    public function test_the_same_message_about_two_things_is_sent_for_each(): void
    {
        $this->switchOn();
        $user = $this->owner();

        $rows = $this->runner(new Due($user, 'awaiting_config_1', 'container:a'), new Due($user, 'awaiting_config_1', 'container:b'))->run();

        $this->assertSame(['sent', 'sent'], $this->outcomes($rows));
    }

    public function test_unsubscribed_users_only_get_urgent_email(): void
    {
        $this->switchOn();
        $user = $this->owner(['unsubscribed_at' => now()]);

        $rows = $this->runner(new Due($user, 'no_container_1'), new Due($user, 'domain_disconnected', 'domain:1', urgent: true))->run();

        $this->assertSame(['no consent', 'sent'], $this->outcomes($rows));
        Notification::assertSentTo($user, FollowUpMail::class, fn (FollowUpMail $mail) => $mail->key === 'domain_disconnected' && $mail->urgent);
        Notification::assertSentToTimes($user, FollowUpMail::class, 1);
    }

    public function test_a_bounced_address_gets_no_email_at_all(): void
    {
        $this->switchOn();
        $user = $this->owner(['email_bounced_at' => now()]);

        $rows = $this->runner(new Due($user, 'domain_disconnected', 'domain:1', urgent: true))->run();

        $this->assertSame(['no consent'], $this->outcomes($rows));
        Notification::assertNothingSent();
    }

    public function test_sms_needs_a_confirmed_number_and_the_box(): void
    {
        $this->switchOn();
        $without = $this->owner(['phone' => '+8801812345678', 'phone_verified_at' => now()]);
        $with = $this->owner($this->withPhone() + ['locale' => 'en']);

        $rows = $this->runner(new Due($without, 'unverified_3', channels: ['sms']), new Due($with, 'unverified_3', channels: ['sms']))->run();

        $this->assertSame(['no consent', 'sent'], $this->outcomes($rows));
        $this->assertCount(1, $this->sms->sent);
        $this->assertSame('+8801712345678', $this->sms->sent[0]['to']);
        $this->assertStringContainsString('Resend email', $this->sms->sent[0]['message']);
        $this->assertStringStartsWith('followup-', $this->sms->sent[0]['key']);
        Notification::assertNothingSent();
    }

    public function test_an_sms_is_written_in_the_users_language(): void
    {
        $this->switchOn();
        $user = $this->owner($this->withPhone());

        $this->runner(new Due($user, 'unverified_3', channels: ['sms']))->run();

        $this->assertSame(trans('followups.unverified_3.sms', ['site' => parse_url(config('platform.frontend_url'), PHP_URL_HOST).'/app'], 'bn'), $this->sms->sent[0]['message']);
    }

    public function test_test_mode_sends_to_the_test_address_only(): void
    {
        $this->switchOn(testMode: true, extra: ['followups.test_email' => 'qa@trackr.test', 'followups.test_phone' => '+8801911111111']);
        $user = $this->owner($this->withPhone());

        $rows = $this->runner(new Due($user, 'unverified_3', channels: ['email', 'sms']))->run();

        $this->assertSame(['sent', 'sent'], $this->outcomes($rows));
        Notification::assertNotSentTo($user, FollowUpMail::class);
        Notification::assertSentOnDemand(FollowUpMail::class, fn (FollowUpMail $mail, array $channels, object $notifiable) => $notifiable->routes['mail'] === 'qa@trackr.test' && $mail->test);
        $this->assertSame('+8801911111111', $this->sms->sent[0]['to']);
        $this->assertDatabaseHas('followup_sends', ['user_id' => $user->id, 'channel' => 'email', 'test' => true]);
    }

    public function test_test_mode_without_a_test_address_sends_and_logs_nothing(): void
    {
        $this->switchOn(testMode: true);
        $user = $this->owner($this->withPhone());

        $rows = $this->runner(new Due($user, 'unverified_3', channels: ['email', 'sms']))->run();

        $this->assertSame(['no test target', 'no test target'], $this->outcomes($rows));
        Notification::assertNothingSent();
        $this->assertCount(0, $this->sms->sent);
        $this->assertDatabaseCount('followup_sends', 0);
    }

    public function test_a_test_send_does_not_use_up_the_real_one(): void
    {
        $this->switchOn(testMode: true, extra: ['followups.test_email' => 'qa@trackr.test']);
        $user = $this->owner();
        $runner = $this->runner(new Due($user, 'unverified_1'));
        $runner->run();

        Settings::set(['followups.test_mode' => false], $this->platformAdmin());

        $this->assertSame(['sent'], $this->outcomes($runner->run()));
        Notification::assertSentToTimes($user, FollowUpMail::class, 1);
    }

    public function test_a_failed_sms_is_released_for_the_next_run(): void
    {
        $this->switchOn();
        $user = $this->owner($this->withPhone());
        $runner = $this->runner(new Due($user, 'unverified_3', channels: ['sms']));

        $this->sms->fail = true;
        $this->assertSame(['failed'], $this->outcomes($runner->run()));
        $this->assertDatabaseCount('followup_sends', 0);

        $this->sms->fail = false;
        $this->assertSame(['sent'], $this->outcomes($runner->run()));
        $this->assertCount(1, $this->sms->sent);
    }

    public function test_a_retried_sms_keeps_its_idempotency_key(): void
    {
        $this->switchOn();
        $user = $this->owner($this->withPhone());
        $runner = $this->runner(new Due($user, 'unverified_3', channels: ['sms']), new Due($user, 'data_stopped', 'container:a', channels: ['sms'], params: ['container' => 'Shop']));

        $this->sms->fail = true;
        $runner->run();
        $this->sms->fail = false;
        $runner->run();

        // The provider may have accepted the first try before it timed out: the same key makes the retry a no-op there.
        [$firstA, $firstB, $retryA, $retryB] = $this->sms->keys;
        $this->assertSame([$firstA, $firstB], [$retryA, $retryB]);
        $this->assertNotSame($firstA, $firstB);
    }

    public function test_an_email_that_could_not_be_delivered_is_released_for_the_next_run(): void
    {
        $this->switchOn();
        $user = $this->owner();
        $runner = $this->runner(new Due($user, 'unverified_1'));
        $runner->run();
        $mail = Notification::sent($user, FollowUpMail::class)->first();

        // What the queue calls after the last retry failed.
        $mail->failed(new \RuntimeException('550 mailbox unavailable'));

        $this->assertDatabaseCount('followup_sends', 0);
        $this->assertSame(['sent'], $this->outcomes($runner->run()));
    }

    public function test_one_delivery_that_blows_up_does_not_stop_the_others(): void
    {
        $this->switchOn();
        $user = $this->owner($this->withPhone());
        $broken = new class implements SmsSender
        {
            public function send(string $to, string $message, string $idempotencyKey): void
            {
                throw new \RuntimeException('boom');
            }
        };
        $rule = new class([new Due($user, 'unverified_3', channels: ['sms']), new Due($user, 'no_container_1')]) implements FollowUpRule
        {
            public function __construct(private array $dues) {}

            public function due(CarbonInterface $now): iterable
            {
                return $this->dues;
            }
        };

        $rows = (new FollowUpRunner($broken, [$rule]))->run();

        $this->assertSame(['failed', 'sent'], $this->outcomes($rows));
        $this->assertSame(['email'], DB::table('followup_sends')->pluck('channel')->all());
    }

    public function test_a_rule_that_blows_up_does_not_stop_the_other_rules(): void
    {
        $this->switchOn();
        $user = $this->owner();
        $broken = new class implements FollowUpRule
        {
            public function due(CarbonInterface $now): iterable
            {
                throw new \RuntimeException('boom');
            }
        };
        $working = new class($user) implements FollowUpRule
        {
            public function __construct(private User $user) {}

            public function due(CarbonInterface $now): iterable
            {
                return [new Due($this->user, 'no_container_1')];
            }
        };

        $rows = (new FollowUpRunner($this->sms, [$broken, $working]))->run();

        $this->assertSame(['sent'], $this->outcomes($rows));
    }

    public function test_an_sms_that_can_wait_is_not_sent_at_night(): void
    {
        $this->switchOn();
        $user = $this->owner($this->withPhone());
        $runner = $this->runner(
            new Due($user, 'data_stopped', 'container:a', channels: ['sms'], params: ['container' => 'Shop']),
            new Due($user, 'domain_disconnected', 'domain:1', channels: ['sms'], params: ['host' => 'sst.shop.com'], urgent: true),
        );

        // 03:00 in Dhaka.
        $this->travelTo(Carbon::parse('2027-03-15 21:00:00', 'UTC'));
        $this->assertSame(['quiet hours', 'sent'], $this->outcomes($runner->run()));
        $this->assertCount(1, $this->sms->sent);
        $this->assertDatabaseCount('followup_sends', 1);

        // 09:30 in Dhaka: the one that waited goes out.
        $this->travelTo(Carbon::parse('2027-03-16 03:30:00', 'UTC'));
        $this->assertSame(['sent', 'already sent'], $this->outcomes($runner->run()));
    }

    public function test_a_dry_run_sends_and_logs_nothing(): void
    {
        $user = $this->owner();

        $rows = $this->runner(new Due($user, 'unverified_1'))->run(dryRun: true);

        $this->assertSame([['email' => $user->email, 'key' => 'unverified_1', 'scope' => '', 'channel' => 'email', 'outcome' => 'would send']], $rows);
        Notification::assertNothingSent();
        $this->assertDatabaseCount('followup_sends', 0);
    }

    public function test_the_command_prints_what_a_dry_run_would_send(): void
    {
        $this->artisan('followups:run', ['--dry-run' => true])->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_the_test_phone_must_be_a_bangladeshi_mobile(): void
    {
        $this->expectException(ValidationException::class);

        Settings::set(['followups.test_phone' => '12345'], $this->platformAdmin());
    }
}
