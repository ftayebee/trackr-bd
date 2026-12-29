<?php

namespace Tests\Feature\FollowUps;

use App\Models\Container;
use App\Models\User;
use App\Notifications\FollowUpMail;
use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRule;
use App\Services\FollowUps\FollowUpRunner;
use App\Services\FollowUps\Rules\AwaitingConfig;
use App\Services\FollowUps\Rules\Away;
use App\Services\FollowUps\Rules\DataStopped;
use App\Services\FollowUps\Rules\EmailUnverified;
use App\Services\FollowUps\Rules\NoContainer;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\SpySms;
use Tests\TestCase;

/** When each follow-up goes out is set in Admin → Settings → Follow-ups, not in the code. */
class EditableTimingsTest extends TestCase
{
    /** @param  array<string, int>  $timings */
    private function timings(array $timings): void
    {
        $values = [];
        foreach ($timings as $name => $value) {
            $values["followups.{$name}"] = $value;
        }
        Settings::set($values, $this->platformAdmin());
    }

    /** @param  array<string, mixed>  $followups */
    private function save(array $followups): TestResponse
    {
        return $this->actingAs($this->platformAdmin())->patchJson('/api/v1/admin/settings', ['followups' => $followups]);
    }

    /** @return list<string> */
    private function keys(string $rule): array
    {
        return array_map(fn (Due $due) => $due->key, [...app($rule)->due(now())]);
    }

    private function after(User|Container $model, int $days, int $hours = 1): void
    {
        $this->travelTo($model->created_at->copy()->addDays($days)->addHours($hours));
    }

    public function test_the_admin_settings_list_every_timing_with_its_default(): void
    {
        $this->actingAs($this->platformAdmin())->getJson('/api/v1/admin/settings')->assertOk()
            ->assertJsonPath('data.followups.day_unverified_1', 1)
            ->assertJsonPath('data.followups.day_unverified_3', 3)
            ->assertJsonPath('data.followups.day_unverified_7', 7)
            ->assertJsonPath('data.followups.day_no_container_1', 1)
            ->assertJsonPath('data.followups.day_no_container_4', 4)
            ->assertJsonPath('data.followups.day_awaiting_config_1', 1)
            ->assertJsonPath('data.followups.day_awaiting_config_3', 3)
            ->assertJsonPath('data.followups.day_away_3', 3)
            ->assertJsonPath('data.followups.data_stopped_hours', 48)
            ->assertJsonPath('data.followups.sms_from_hour', 9)
            ->assertJsonPath('data.followups.sms_until_hour', 21);
    }

    public function test_the_email_reminders_go_out_on_the_days_set_in_the_admin_panel(): void
    {
        Settings::set(['signup.require_verification' => true], $this->platformAdmin());
        $this->save(['day_unverified_1' => 2, 'day_unverified_3' => 5, 'day_unverified_7' => 10])->assertOk()
            ->assertJsonPath('data.followups.day_unverified_3', 5);
        [$user] = $this->userWithWorkspace();
        $user->forceFill(['email_verified_at' => null])->save();

        $this->after($user, 1);
        $this->assertSame([], $this->keys(EmailUnverified::class));

        $this->after($user, 2);
        $this->assertSame(['unverified_1'], $this->keys(EmailUnverified::class));

        // The second reminder is the one that also sends an SMS, whichever day it is on.
        $this->after($user, 5);
        [$second] = [...app(EmailUnverified::class)->due(now())];
        $this->assertSame(['unverified_3', ['email', 'sms']], [$second->key, $second->channels]);

        $this->after($user, 7, 2);
        $this->assertSame([], $this->keys(EmailUnverified::class));

        $this->after($user, 10);
        $this->assertSame(['unverified_7'], $this->keys(EmailUnverified::class));
    }

    public function test_the_no_container_reminders_follow_their_days(): void
    {
        $this->timings(['day_no_container_1' => 2, 'day_no_container_4' => 9]);
        [$user] = $this->userWithWorkspace();

        $this->after($user, 1);
        $this->assertSame([], $this->keys(NoContainer::class));
        $this->after($user, 2);
        $this->assertSame(['no_container_1'], $this->keys(NoContainer::class));
        $this->after($user, 4);
        $this->assertSame([], $this->keys(NoContainer::class));
        $this->after($user, 9);
        $this->assertSame(['no_container_4'], $this->keys(NoContainer::class));
    }

    public function test_the_awaiting_config_reminders_follow_their_days_and_the_email_names_the_day(): void
    {
        $this->timings(['day_awaiting_config_1' => 2, 'day_awaiting_config_3' => 6]);
        [$user, $workspace] = $this->userWithWorkspace();
        $user->forceFill(['locale' => 'en'])->save();
        $container = $this->makeContainer($workspace);

        $this->after($container, 1);
        $this->assertSame([], $this->keys(AwaitingConfig::class));
        $this->after($container, 2);
        $this->assertSame(['awaiting_config_1'], $this->keys(AwaitingConfig::class));
        $this->after($container, 6);
        [$second] = [...app(AwaitingConfig::class)->due(now())];
        $this->assertSame('awaiting_config_3', $second->key);

        $mail = (new FollowUpMail($user, $second->key, $second->params))->toMail($user);
        $this->assertStringContainsString('was created 6 days ago', $mail->introLines[0]);
    }

    public function test_the_away_reminder_follows_its_day(): void
    {
        $this->timings(['day_away_3' => 6]);
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        DB::table('containers')->where('id', $container->id)->update(['status' => 'running']);
        $user->forceFill(['last_seen_at' => $user->created_at])->save();

        $this->after($user, 4);
        $this->assertSame([], $this->keys(Away::class));
        $this->after($user, 6);
        $this->assertSame(['away_3'], $this->keys(Away::class));
    }

    public function test_data_stopped_waits_the_hours_set_in_the_admin_panel_and_says_so(): void
    {
        $this->timings(['data_stopped_hours' => 72]);
        [, $otherWorkspace] = $this->userWithWorkspace('Barbara Liskov');
        $other = $this->makeContainer($otherWorkspace, 'eu');
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace, 'eu');
        DB::table('containers')->whereIn('id', [$other->id, $container->id])
            ->update(['name' => 'Shop', 'status' => 'running', 'first_request_at' => now()->subMonth()]);
        // Another customer has requests in every hour: our own counting works.
        $first = now()->utc()->startOfHour()->subHours(300);
        $rows = [];
        for ($i = 0; $i < 600; $i++) {
            $rows[] = ['container_id' => $other->id, 'hour' => $first->copy()->addHours($i), 'requests' => 10];
        }
        DB::table('usage_hourly')->insert($rows);
        $hour = now()->utc()->startOfHour()->subHours(2);
        DB::table('usage_hourly')->insert(['container_id' => $container->id, 'hour' => $hour, 'requests' => 500]);
        $last = $hour->copy()->addHour();

        $this->travelTo($last->copy()->addHours(49));
        $this->assertSame([], $this->keys(DataStopped::class));

        $this->travelTo($last->copy()->addHours(72)->addMinutes(5));
        [$due] = [...app(DataStopped::class)->due(now())];
        $this->assertSame('data_stopped', $due->key);

        $english = (new FollowUpMail($user->forceFill(['locale' => 'en']), $due->key, $due->params))->toMail($user);
        $this->assertSame('Shop has received no data for 72 hours', $english->subject);
        $this->assertStringContainsString('for the last 72 hours', $english->introLines[0]);
        $bangla = (new FollowUpMail($user->forceFill(['locale' => 'bn']), $due->key, $due->params))->toMail($user);
        $this->assertSame('Shop ৭২ ঘণ্টা ধরে কোনো ডেটা পায়নি', $bangla->subject);
    }

    public function test_sms_that_can_wait_go_out_in_the_hours_set_in_the_admin_panel(): void
    {
        Notification::fake();
        $sms = new SpySms;
        Settings::set(['followups.enabled' => true, 'followups.test_mode' => false], $this->platformAdmin());
        [$user] = $this->userWithWorkspace();
        $user->forceFill(['locale' => 'en', 'phone' => '+8801712345678', 'phone_verified_at' => now(), 'sms_opt_in_at' => now()])->save();
        $due = new Due($user->fresh(), 'data_stopped', 'container:a', channels: ['sms'], params: ['container' => 'Shop']);
        $rule = new class($due) implements FollowUpRule
        {
            public function __construct(private Due $item) {}

            public function due(CarbonInterface $now): iterable
            {
                return [$this->item];
            }
        };
        $runner = new FollowUpRunner($sms, [$rule]);

        // 22:00 in Dhaka: outside the default 09:00 to 21:00.
        $this->travelTo(Carbon::parse('2027-03-15 16:00:00', 'UTC'));
        $this->assertSame(['quiet hours'], array_column($runner->run(), 'outcome'));

        $this->timings(['sms_from_hour' => 7, 'sms_until_hour' => 23]);
        $this->assertSame(['sent'], array_column($runner->run(), 'outcome'));
        $this->assertStringContainsString('48 hours', $sms->sent[0]['message']);
    }

    public function test_a_timing_outside_its_range_is_refused(): void
    {
        $this->save(['day_unverified_1' => 0])->assertStatus(422)->assertJsonValidationErrors('followups.day_unverified_1');
        $this->save(['day_no_container_4' => 61])->assertStatus(422)->assertJsonValidationErrors('followups.day_no_container_4');
        $this->save(['day_away_3' => 'soon'])->assertStatus(422)->assertJsonValidationErrors('followups.day_away_3');
        $this->save(['data_stopped_hours' => 12])->assertStatus(422)->assertJsonValidationErrors('followups.data_stopped_hours');
        $this->save(['data_stopped_hours' => 200])->assertStatus(422)->assertJsonValidationErrors('followups.data_stopped_hours');
        $this->save(['sms_from_hour' => 24])->assertStatus(422)->assertJsonValidationErrors('followups.sms_from_hour');

        $this->assertSame(1, Settings::get('followups.day_unverified_1'));
        $this->assertSame(48, Settings::get('followups.data_stopped_hours'));
    }

    public function test_a_later_reminder_must_come_after_the_one_before_it(): void
    {
        $this->save(['day_unverified_1' => 4, 'day_unverified_3' => 4, 'day_unverified_7' => 7])
            ->assertStatus(422)->assertJsonValidationErrors('followups.day_unverified_3');
        // Only one field sent: it is checked against the day already saved for the reminder before it.
        $this->save(['day_no_container_4' => 1])->assertStatus(422)->assertJsonValidationErrors('followups.day_no_container_4');
        $this->save(['day_awaiting_config_1' => 3])->assertStatus(422)->assertJsonValidationErrors('followups.day_awaiting_config_1');
        $this->save(['sms_from_hour' => 10, 'sms_until_hour' => 10])->assertStatus(422)->assertJsonValidationErrors('followups.sms_until_hour');

        $this->save(['day_awaiting_config_1' => 3, 'day_awaiting_config_3' => 8])->assertOk();
        $this->assertSame([3, 8], [Settings::get('followups.day_awaiting_config_1'), Settings::get('followups.day_awaiting_config_3')]);
    }

    public function test_the_texts_page_offers_the_time_as_a_placeholder_and_previews_it(): void
    {
        $this->timings(['data_stopped_hours' => 96, 'day_awaiting_config_3' => 5]);
        $admin = $this->platformAdmin();

        $messages = collect($this->actingAs($admin)->getJson('/api/v1/admin/followup-texts')->assertOk()->json('data.messages'))->keyBy('key');
        $this->assertSame(['container', 'hours'], $messages['data_stopped']['placeholders']['subject']);
        $this->assertSame(['container', 'hours', 'site', 'url'], $messages['data_stopped']['placeholders']['sms']);
        $this->assertSame(['container', 'days'], $messages['awaiting_config_3']['placeholders']['lines']);
        $this->assertSame(['container'], $messages['awaiting_config_1']['placeholders']['lines']);
        // No label promises a day or an hour count that the settings can change.
        foreach ($messages as $message) {
            $this->assertDoesNotMatchRegularExpression('/\d/', $message['label']);
        }

        $this->actingAs($admin)->postJson('/api/v1/admin/followup-texts/data_stopped/en/preview', ['parts' => ['subject' => 'Silent for :hours hours']])
            ->assertOk()->assertJsonPath('data.subject', 'Silent for 96 hours');
        $preview = $this->actingAs($admin)->postJson('/api/v1/admin/followup-texts/awaiting_config_3/en/preview', ['parts' => ['subject' => '']])->assertOk();
        $this->assertStringContainsString('created 5 days ago', $preview->json('data.html'));
    }
}
