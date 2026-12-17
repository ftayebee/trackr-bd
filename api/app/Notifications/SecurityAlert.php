<?php

namespace App\Notifications;

use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use App\Support\MailBranding;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Tells the account owner about a change to how they sign in, so a stranger's change doesn't go unnoticed. */
class SecurityAlert extends Notification implements ShouldQueue
{
    use Queueable, RetriesMail;

    public const KINDS = ['password_changed', 'email_changed', 'two_factor_enabled', 'two_factor_disabled'];

    /** @param  string|null  $detail  the new address, for email_changed */
    public function __construct(public string $kind, public ?string $detail = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        [$subject, $line] = match ($this->kind) {
            'password_changed' => ['Your Trackr password was changed', 'The password for your Trackr account was just changed.'],
            'email_changed' => ['Your Trackr email address was changed', "The email address for your Trackr account was changed to {$this->detail}. Emails about the account now go there."],
            'two_factor_enabled' => ['Two-factor authentication is on', 'Two-factor authentication was turned on for your Trackr account. Signing in now needs a code from your authenticator app.'],
            'two_factor_disabled' => ['Two-factor authentication was turned off', 'Two-factor authentication was turned off for your Trackr account. Signing in now needs only your password.'],
        };
        $support = MailBranding::footer()['support'];

        return (new TrackrMailMessage)->greetingFor($notifiable)
            ->subject($subject)
            ->line($line)
            ->line("If this wasn't you, reset your password now".($support ? " and contact {$support}." : '.'))
            ->action('Reset password', rtrim(config('platform.frontend_url'), '/').'/forgot-password')
            ->line("If it was you, there's nothing else to do.")
            ->reason("You're receiving this because it's a security notice about your Trackr account.");
    }
}
