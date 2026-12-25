<?php

namespace Tests\Feature;

use App\Models\WorkspaceInvitation;
use App\Notifications\Messages\TrackrMailMessage;
use App\Notifications\WorkspaceInvitationNotification;
use App\Support\MailBranding;
use App\Support\MailPreviews;
use App\Support\Settings;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification as Notifications;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class MailLayoutTest extends TestCase
{
    private function brand(): void
    {
        Settings::set([
            'company.legal_name' => 'Trackr Ltd',
            'company.address' => 'House 1, Road 2, Dhaka',
            'company.support_email' => 'support@trackr.test',
        ], $this->platformAdmin());
    }

    private function message(): TrackrMailMessage
    {
        return (new TrackrMailMessage)->subject('Hi')->line('Body text here.')
            ->action('Open', 'https://x.test/open')->reason('You have a Trackr account.');
    }

    /** Sends one notification through the real mail channel into the array transport. */
    private function sendAndCapture(TrackrMailMessage $message): Email
    {
        config(['mail.default' => 'array']);
        app()->forgetInstance('mail.manager');
        app()->forgetInstance('mailer');
        Settings::applyMailConfig();
        config(['mail.default' => 'array']);

        Notifications::route('mail', 'reader@example.com')->notifyNow(new class($message) extends Notification
        {
            public function __construct(private TrackrMailMessage $message) {}

            public function via(object $notifiable): array
            {
                return ['mail'];
            }

            public function toMail(object $notifiable): TrackrMailMessage
            {
                return $this->message;
            }
        });

        $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);

        return $messages[0]->getOriginalMessage();
    }

    public function test_notification_uses_trackr_layout(): void
    {
        $this->brand();

        $html = (string) $this->message()->render();

        $this->assertStringContainsString(MailBranding::logoUrl(), $html);
        $this->assertStringContainsString('You have a Trackr account.', $html);
        $this->assertStringContainsString('Trackr Ltd', $html);
        $this->assertStringContainsString('House 1, Road 2, Dhaka', $html);
        $this->assertStringContainsString('support@trackr.test', $html);
        $this->assertStringContainsString('The Trackr team', $html);
        $this->assertStringNotContainsString('Laravel', $html);
    }

    public function test_layout_uses_the_logo_navy_and_lime_not_the_old_teal(): void
    {
        $this->brand();

        $html = strtolower((string) $this->message()->action('Open Trackr', 'https://trackr.test/app')->render());

        // Navy (#0b1530, the wordmark) for headings and button text; lime (#a7f101, the "BD" badge) for the
        // button and the card's top bar; a dark leaf green (#3d7a0c) for links, readable on white.
        $this->assertMatchesRegularExpression('/class="button button-primary"[^>]*style="[^"]*background-color: #a7f101/', $html);
        $this->assertMatchesRegularExpression('/class="button button-primary"[^>]*style="[^"]*color: #0b1530/', $html);
        $this->assertMatchesRegularExpression('/<h1[^>]*style="[^"]*color: #0b1530/', $html);
        $this->assertStringContainsString('border-top: 4px solid #a7f101', $html);
        $this->assertStringContainsString('#3d7a0c', $html);
        foreach (['#087f74', '#0b655e', '#0e9f8f', '#57d7c4', '#c9f5ec', '#effcf9', '#0f4440', '#0b1416', '#111d20', '#0f2a28'] as $teal) {
            $this->assertStringNotContainsString($teal, $html, "Old teal {$teal} is still in the email.");
        }
    }

    public function test_logo_url_defaults_to_frontend_and_setting_overrides_it(): void
    {
        $this->assertSame(rtrim(config('platform.frontend_url'), '/').'/email/logo.png', MailBranding::logoUrl());

        Settings::set(['company.logo_url' => 'https://cdn.example.com/logo.png'], $this->platformAdmin());

        $this->assertSame('https://cdn.example.com/logo.png', MailBranding::logoUrl());
    }

    public function test_plain_text_version_exists(): void
    {
        $email = $this->sendAndCapture($this->message());

        $this->assertStringContainsString('Body text here.', (string) $email->getTextBody());
        $this->assertStringContainsString('https://x.test/open', (string) $email->getTextBody());
        $this->assertStringNotContainsString('<table', (string) $email->getTextBody());
        $this->assertStringContainsString('Body text here.', (string) $email->getHtmlBody());
    }

    public function test_reply_to_is_support_email(): void
    {
        $this->brand();

        $email = $this->sendAndCapture($this->message());

        $this->assertSame('support@trackr.test', $email->getReplyTo()[0]->getAddress());
    }

    public function test_no_reply_to_without_support_email(): void
    {
        $email = $this->sendAndCapture($this->message());

        $this->assertSame([], $email->getReplyTo());
    }

    public function test_preview_command_writes_files(): void
    {
        $dir = storage_path('framework/testing/mail-previews-'.uniqid());

        $this->artisan('mail:preview', ['--dir' => $dir])->assertSuccessful();

        $this->assertNotEmpty(File::glob("{$dir}/*.html"));
        File::deleteDirectory($dir);
    }

    public function test_preview_route_serves_emails_in_local_only(): void
    {
        $this->get('/dev/mail/layout-sample')->assertNotFound();

        $this->app['env'] = 'local';
        $this->get('/dev/mail')->assertOk()->assertSee('layout-sample');
        $this->get('/dev/mail/layout-sample')->assertOk()->assertSee(MailBranding::logoUrl(), false);
        $this->get('/dev/mail/no-such-email')->assertNotFound();
    }

    /** Every customer email, by its preview name, and the start of the line saying why the reader got it. */
    public static function customerEmails(): array
    {
        $manage = "You're receiving this because you manage Main site on Trackr.";
        $billing = "You're receiving this because you're a billing contact for Ada's workspace.";

        return [
            'verify email' => ['verify-email', "You're receiving this because this address was used to sign up for Trackr."],
            'welcome' => ['welcome', "You're receiving this because you just created a Trackr account."],
            'reset password' => ['reset-password', "You're receiving this because someone asked to reset the password for this account."],
            'password changed' => ['security-password-changed', "You're receiving this because it's a security notice about your Trackr account."],
            'email changed' => ['security-email-changed', "You're receiving this because it's a security notice about your Trackr account."],
            '2fa on' => ['security-2fa-on', "You're receiving this because it's a security notice about your Trackr account."],
            '2fa off' => ['security-2fa-off', "You're receiving this because it's a security notice about your Trackr account."],
            'domain active' => ['domain-active', $manage],
            'domain failed' => ['domain-failed', $manage],
            'domain limit started' => ['domain-limit-started', $manage],
            'domain limit reminder' => ['domain-limit-reminder', $manage],
            'domain limit ended' => ['domain-limit-ended', $manage],
            'usage warning' => ['usage-warn', "You're receiving this because you manage Ada's workspace on Trackr."],
            'usage grace' => ['usage-grace', "You're receiving this because you manage Ada's workspace on Trackr."],
            'usage paused' => ['usage-paused', "You're receiving this because you manage Ada's workspace on Trackr."],
            'plan ending (comp)' => ['plan-ending-comp', $billing],
            'plan ending (cancelled)' => ['plan-ending-cancelled', $billing],
            'moved to free' => ['moved-to-free', $billing],
            'invoice issued' => ['invoice-issued', $billing],
            'invoice overdue' => ['invoice-overdue', $billing],
            'payment received' => ['payment-received', $billing],
            'payment failed' => ['payment-failed', $billing],
            'invitation' => ['invitation', "Ada Lovelace invited this address. If you weren't expecting it, you can ignore this email."],
            'alert channel' => ['alert-channel', "You're receiving this because this address is on an email channel in Trackr's admin notifications."],
            'test email' => ['test-email', "An admin sent this from Trackr's settings to check email delivery."],
        ];
    }

    #[DataProvider('customerEmails')]
    public function test_every_customer_email_uses_the_layout(string $name, string $reason): void
    {
        $html = MailPreviews::render($name);

        $this->assertNotNull($html, "No preview named {$name}");
        $this->assertStringContainsString(MailBranding::logoUrl(), $html);
        $this->assertStringContainsString($reason, html_entity_decode($html, ENT_QUOTES));
    }

    public function test_invoice_emails_show_a_summary_table(): void
    {
        $html = MailPreviews::render('invoice-issued');

        $this->assertStringContainsString('class="table"', $html);
        $this->assertMatchesRegularExpression('/TRK-\d{6}/', $html);
        $this->assertStringContainsString('Pro', $html);
    }

    public function test_names_cannot_add_links_to_an_invitation(): void
    {
        [$owner, $workspace] = $this->userWithWorkspace();
        $owner->forceFill(['name' => '[Reset password](https://evil.example/a)'])->save();
        $workspace->forceFill(['name' => '<https://evil.example/b> **Urgent**'])->save();
        $invitation = WorkspaceInvitation::create([
            'workspace_id' => $workspace->id, 'email' => 'new@example.com', 'role' => 'developer',
            'token_hash' => hash('sha256', 'tok'), 'invited_by' => $owner->id, 'expires_at' => now()->addDays(7),
        ]);

        $html = (string) (new WorkspaceInvitationNotification($invitation, 'tok'))->toMail(new AnonymousNotifiable)->render();

        $this->assertStringNotContainsString('evil.example/a"', $html);
        $this->assertStringNotContainsString('href="https://evil.example/b', $html);
        $this->assertStringNotContainsString('<strong>Urgent</strong>', $html);
        $this->assertStringContainsString('[Reset password](https://evil.example/a)', html_entity_decode($html, ENT_QUOTES));
    }
}
