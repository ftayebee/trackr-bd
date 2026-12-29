<?php

namespace Tests\Feature\FollowUps;

use App\Models\User;
use App\Notifications\FollowUpMail;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class FollowUpMailTest extends TestCase
{
    private const URL = 'https://x.test/app';

    private function rahim(?string $locale = null): User
    {
        $user = User::factory()->create(['name' => 'Rahim Uddin', 'email' => 'rahim@example.com']);
        $user->forceFill(['locale' => $locale])->save();

        return $user;
    }

    public function test_it_is_written_in_the_users_language_with_the_unsubscribe_link(): void
    {
        $bangla = $this->rahim();
        $mail = (new FollowUpMail($bangla, 'unverified_1', ['url' => self::URL]))->toMail($bangla);

        $this->assertSame(trans('followups.unverified_1.subject', [], 'bn'), $mail->subject);
        $this->assertSame('হ্যালো Rahim,', $mail->greeting);
        $this->assertSame(self::URL, $mail->actionUrl);
        $this->assertStringContainsString($bangla->unsubscribeUrl(), (string) $mail->render());

        $english = $bangla->forceFill(['locale' => 'en']);
        $mail = (new FollowUpMail($english, 'unverified_1', ['url' => self::URL]))->toMail($english);

        $this->assertSame('Confirm your email to start using Trackr', $mail->subject);
        $this->assertSame('Hi Rahim,', $mail->greeting);
        $this->assertSame('Open Trackr', $mail->actionText);
        $this->assertStringContainsString($english->unsubscribeUrl(), (string) $mail->render());
    }

    public function test_it_is_built_for_the_user_even_when_sent_to_the_test_address(): void
    {
        $user = $this->rahim('en');

        $mail = (new FollowUpMail($user, 'unverified_1', ['url' => self::URL], test: true))->toMail(Notification::route('mail', 'qa@trackr.test'));

        $this->assertSame('[Test for rahim@example.com] Confirm your email to start using Trackr', $mail->subject);
        $this->assertSame('Hi Rahim,', $mail->greeting);
    }

    public function test_a_test_email_cannot_unsubscribe_the_real_customer(): void
    {
        $user = $this->rahim('en');
        $mail = new FollowUpMail($user, 'unverified_1', ['url' => self::URL], test: true);

        $html = (string) $mail->toMail(Notification::route('mail', 'qa@trackr.test'))->render();
        $this->assertStringNotContainsString('/unsubscribe?t=', $html);
        $this->assertStringContainsString('Unsubscribe', $html);

        config(['mail.default' => 'array']);
        app()->forgetInstance('mail.manager');
        app()->forgetInstance('mailer');
        Settings::applyMailConfig();
        config(['mail.default' => 'array']);
        Notification::route('mail', 'qa@trackr.test')->notifyNow($mail);
        $email = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()[0]->getOriginalMessage();
        $this->assertFalse($email->getHeaders()->has('List-Unsubscribe'));
    }

    public function test_a_name_someone_typed_cannot_become_a_link(): void
    {
        $user = $this->rahim('en');

        $mail = (new FollowUpMail($user, 'awaiting_config_1', ['url' => self::URL, 'container' => '[click](http://evil.test)']))->toMail($user);

        $this->assertStringNotContainsString('href="http://evil.test"', (string) $mail->render());
    }

    public function test_it_carries_the_one_click_headers(): void
    {
        $user = $this->rahim('en');
        config(['mail.default' => 'array']);
        app()->forgetInstance('mail.manager');
        app()->forgetInstance('mailer');
        Settings::applyMailConfig();
        config(['mail.default' => 'array']);

        $user->notifyNow(new FollowUpMail($user, 'unverified_1', ['url' => self::URL]));

        $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        /** @var Email $email */
        $email = $messages[0]->getOriginalMessage();
        $this->assertSame('<'.$user->unsubscribeUrl().'>', $email->getHeaders()->get('List-Unsubscribe')->getBodyAsString());
        $this->assertSame('List-Unsubscribe=One-Click', $email->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString());
    }

    public function test_an_urgent_alert_offers_no_unsubscribe_it_would_not_honour(): void
    {
        $user = $this->rahim('en');
        $alert = new FollowUpMail($user, 'domain_disconnected', ['url' => self::URL, 'host' => 'sst.shop.com', 'container' => 'Shop'], urgent: true);

        $html = (string) $alert->toMail($user)->render();
        $this->assertStringNotContainsString('/unsubscribe?t=', $html);
        $this->assertStringContainsString('sent even if you unsubscribed', $html);

        config(['mail.default' => 'array']);
        app()->forgetInstance('mail.manager');
        app()->forgetInstance('mailer');
        Settings::applyMailConfig();
        config(['mail.default' => 'array']);
        $user->notifyNow($alert);
        $email = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()[0]->getOriginalMessage();
        $this->assertFalse($email->getHeaders()->has('List-Unsubscribe'));
    }

    public function test_it_goes_through_the_follow_up_mailer_only_when_one_is_set(): void
    {
        $user = $this->rahim();
        $build = fn () => (new FollowUpMail($user, 'unverified_1', ['url' => self::URL]))->toMail($user);

        config(['mail.mailers.followups.host' => null]);
        $this->assertNull($build()->mailer);

        config(['mail.mailers.followups.host' => 'smtp.resend.com']);
        $this->assertSame('followups', $build()->mailer);
    }
}
