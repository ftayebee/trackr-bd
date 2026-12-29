<?php

namespace Tests\Feature\FollowUps;

use App\Models\User;
use App\Notifications\FollowUpMail;
use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRule;
use App\Services\FollowUps\FollowUpRunner;
use App\Services\FollowUps\Messages;
use App\Services\FollowUps\Texts;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\SpySms;
use Tests\TestCase;

/** Follow-up texts are edited in the admin panel; the language files only hold the defaults. */
class EditableTextsTest extends TestCase
{
    private const URL = 'https://trackr.test/app';

    private function customer(string $locale = 'en'): User
    {
        $user = User::factory()->create(['name' => 'Rahim Uddin']);
        $user->forceFill(['locale' => $locale])->save();

        return $user;
    }

    private function save(string $key, string $locale, array $parts): TestResponse
    {
        return $this->actingAs($this->platformAdmin())->putJson("/api/v1/admin/followup-texts/{$key}/{$locale}", ['parts' => $parts]);
    }

    private function mail(User $user, string $key = 'unverified_1', array $params = []): object
    {
        return (new FollowUpMail($user, $key, $params + ['url' => self::URL]))->toMail($user);
    }

    public function test_the_admin_list_shows_every_message_with_its_default_text(): void
    {
        $messages = collect($this->actingAs($this->platformAdmin())->getJson('/api/v1/admin/followup-texts')->assertOk()->json('data.messages'))->keyBy('key');

        $this->assertSame(['shared', ...array_keys(Messages::CHANNELS)], $messages->keys()->all());
        $this->assertSame(
            ['value' => trans('followups.unverified_1.subject', [], 'bn'), 'default' => trans('followups.unverified_1.subject', [], 'bn'), 'custom' => false],
            $messages['unverified_1']['texts']['bn']['subject'],
        );
        $this->assertSame(implode("\n\n", trans('followups.unverified_1.lines', [], 'en')), $messages['unverified_1']['texts']['en']['lines']['value']);
        $this->assertSame(['sms'], array_keys($messages['payment_due']['texts']['en']));
        $this->assertSame(['greeting', 'greeting_plain', 'salutation', 'unsubscribe'], array_keys($messages['shared']['texts']['en']));
        $this->assertSame(['container'], $messages['awaiting_config_1']['placeholders']['lines']);
        $this->assertSame(['container', 'hours', 'site', 'url'], $messages['data_stopped']['placeholders']['sms']);
    }

    public function test_an_edited_text_is_what_the_email_says_in_that_language_only(): void
    {
        $this->save('unverified_1', 'en', ['subject' => 'Please confirm your address', 'lines' => "First paragraph.\n\nSecond paragraph.", 'action' => 'Sign in'])
            ->assertOk()
            ->assertJsonPath('data.texts.en.subject', ['value' => 'Please confirm your address', 'default' => 'Confirm your email to start using Trackr', 'custom' => true])
            ->assertJsonPath('data.texts.en.reason.custom', false);

        $mail = $this->mail($this->customer('en'));
        $this->assertSame('Please confirm your address', $mail->subject);
        $this->assertSame(['First paragraph.', 'Second paragraph.'], $mail->introLines);
        $this->assertSame('Sign in', $mail->actionText);
        $this->assertSame(trans('followups.unverified_1.reason', [], 'en'), $mail->viewData['reason']);

        $this->assertSame(trans('followups.unverified_1.subject', [], 'bn'), $this->mail($this->customer('bn'))->subject);
    }

    public function test_placeholders_in_an_edited_line_are_filled_and_typed_names_stay_plain_text(): void
    {
        $this->save('awaiting_config_1', 'en', ['subject' => ':container is waiting', 'lines' => 'Your container :container has no config yet.'])->assertOk();

        $mail = $this->mail($this->customer('en'), 'awaiting_config_1', ['container' => '[Shop](https://evil.example)']);

        $this->assertSame('[Shop](https://evil.example) is waiting', $mail->subject);
        $this->assertStringNotContainsString('href="https://evil.example"', (string) $mail->render());
        $this->assertStringContainsString('has no config yet.', (string) $mail->render());
    }

    public function test_the_shared_greeting_and_sign_off_can_be_edited(): void
    {
        $this->save('shared', 'en', ['greeting' => 'Dear :name,', 'salutation' => 'Team Trackr BD'])->assertOk();

        $mail = $this->mail($this->customer('en'));

        $this->assertSame('Dear Rahim,', $mail->greeting);
        $this->assertSame('Team Trackr BD', $mail->salutation);
    }

    public function test_an_edited_sms_is_what_gets_sent(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-03-15 06:00:00', 'UTC'));
        $this->save('data_stopped', 'bn', ['sms' => 'Trackr: :container বন্ধ আছে। :site'])->assertOk();
        Settings::set(['followups.enabled' => true, 'followups.test_mode' => false]);
        [$user] = $this->userWithWorkspace();
        $user->forceFill(['phone' => '+8801712345678', 'phone_verified_at' => now(), 'sms_opt_in_at' => now()])->save();
        $sms = new SpySms;
        $rule = new class(new Due($user->fresh(), 'data_stopped', 'container:a', channels: ['sms'], params: ['container' => 'Shop'])) implements FollowUpRule
        {
            public function __construct(private Due $due) {}

            public function due(CarbonInterface $now): iterable
            {
                return [$this->due];
            }
        };

        (new FollowUpRunner($sms, [$rule]))->run();

        $this->assertCount(1, $sms->sent);
        $this->assertStringStartsWith('Trackr: Shop বন্ধ আছে। ', $sms->sent[0]['message']);
        $this->assertStringNotContainsString(':site', $sms->sent[0]['message']);
    }

    public function test_a_placeholder_the_message_does_not_have_is_refused(): void
    {
        $this->save('unverified_1', 'en', ['subject' => 'About :container'])
            ->assertUnprocessable()->assertJsonValidationErrors(['parts.subject']);
        $this->save('unverified_1', 'en', ['action' => 'Open :site'])
            ->assertUnprocessable()->assertJsonValidationErrors(['parts.action']);

        $this->assertDatabaseCount('followup_texts', 0);
    }

    public function test_the_unsubscribe_line_must_keep_its_link(): void
    {
        $this->save('shared', 'en', ['unsubscribe' => 'You can stop these emails in your account.'])
            ->assertUnprocessable()->assertJsonValidationErrors(['parts.unsubscribe']);

        $this->save('shared', 'en', ['unsubscribe' => 'Stop these emails: [unsubscribe](:url).'])->assertOk();
    }

    public function test_a_part_the_message_does_not_have_and_an_overlong_text_are_refused(): void
    {
        $this->save('payment_due', 'en', ['subject' => 'Payment'])->assertUnprocessable()->assertJsonValidationErrors(['parts.subject']);
        $this->save('unverified_1', 'en', ['subject' => str_repeat('a', 151)])->assertUnprocessable()->assertJsonValidationErrors(['parts.subject']);
        $this->save('unverified_1', 'en', ['lines' => implode("\n", array_fill(0, 9, 'A paragraph.'))])->assertUnprocessable()->assertJsonValidationErrors(['parts.lines']);
    }

    public function test_an_emptied_text_and_a_reset_go_back_to_the_default(): void
    {
        $this->save('unverified_1', 'en', ['subject' => 'Changed', 'action' => 'Go'])->assertOk();

        $this->save('unverified_1', 'en', ['subject' => ''])->assertOk()
            ->assertJsonPath('data.texts.en.subject.custom', false)
            ->assertJsonPath('data.texts.en.action.custom', true);
        $this->assertSame('Confirm your email to start using Trackr', $this->mail($this->customer('en'))->subject);

        $this->actingAs($this->platformAdmin())->deleteJson('/api/v1/admin/followup-texts/unverified_1/en')->assertOk()
            ->assertJsonPath('data.texts.en.action.custom', false);
        $this->assertSame('Open Trackr', $this->mail($this->customer('en'))->actionText);
        $this->assertDatabaseCount('followup_texts', 0);
    }

    public function test_saving_the_default_text_unchanged_stores_nothing(): void
    {
        $this->save('unverified_1', 'en', ['subject' => 'Confirm your email to start using Trackr', 'lines' => implode("\n\n", trans('followups.unverified_1.lines', [], 'en'))])
            ->assertOk()->assertJsonPath('data.texts.en.subject.custom', false)->assertJsonPath('data.texts.en.lines.custom', false);

        $this->assertDatabaseCount('followup_texts', 0);
    }

    public function test_a_preview_shows_the_typed_text_without_saving_it(): void
    {
        $response = $this->actingAs($this->platformAdmin())->postJson('/api/v1/admin/followup-texts/data_stopped/en/preview', [
            'parts' => ['subject' => 'No data from :container', 'lines' => 'We see nothing from :container.', 'sms' => 'Trackr: :container is silent. :site'],
        ])->assertOk();

        $this->assertSame('No data from Main site', $response->json('data.subject'));
        $this->assertStringContainsString('We see nothing from Main site.', $response->json('data.html'));
        $this->assertStringStartsWith('Trackr: Main site is silent. ', $response->json('data.sms'));
        $this->assertStringNotContainsString('/unsubscribe?t=', $response->json('data.html'));

        $this->assertDatabaseCount('followup_texts', 0);
        $this->assertSame(trans('followups.data_stopped.subject', ['container' => 'Shop', 'hours' => 48], 'en'), $this->mail($this->customer('en'), 'data_stopped', ['container' => 'Shop'])->subject);
    }

    public function test_a_preview_refuses_what_saving_would_refuse(): void
    {
        $this->actingAs($this->platformAdmin())->postJson('/api/v1/admin/followup-texts/unverified_1/en/preview', ['parts' => ['subject' => 'About :host']])
            ->assertUnprocessable()->assertJsonValidationErrors(['parts.subject']);
    }

    public function test_only_admins_reach_the_texts_and_unknown_messages_are_not_found(): void
    {
        [$user] = $this->userWithWorkspace();
        $this->actingAs($user)->getJson('/api/v1/admin/followup-texts')->assertForbidden();
        $this->actingAs($user)->putJson('/api/v1/admin/followup-texts/unverified_1/en', ['parts' => ['subject' => 'x']])->assertForbidden();

        $this->save('nope', 'en', ['subject' => 'x'])->assertNotFound();
        $this->save('unverified_1', 'fr', ['subject' => 'x'])->assertNotFound();
    }

    public function test_a_change_is_audited_without_the_text(): void
    {
        $this->save('unverified_1', 'en', ['subject' => 'A secret new subject'])->assertOk();

        $log = DB::table('audit_logs')->where('action', 'followup_text.updated')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('unverified_1', (string) json_encode($log));
        $this->assertStringNotContainsString('A secret new subject', (string) json_encode($log));
    }

    public function test_every_default_text_passes_the_rules_an_edit_must_pass(): void
    {
        foreach (Texts::LOCALES as $locale) {
            foreach (['shared', ...array_keys(Messages::CHANNELS)] as $key) {
                $defaults = [];
                foreach (Texts::parts($key) as $part) {
                    $defaults[$part] = Texts::default($key, $part, $locale);
                }
                $this->assertSame([], Texts::errors($key, $defaults), "{$locale} {$key} defaults break the editing rules.");
            }
        }
    }
}
