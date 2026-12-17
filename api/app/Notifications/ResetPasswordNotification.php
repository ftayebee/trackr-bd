<?php

namespace App\Notifications;

use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Laravel's reset notification (same token handling) in the Trackr layout, linking to the Nuxt page. */
class ResetPasswordNotification extends ResetPassword implements ShouldQueue
{
    use Queueable, RetriesMail;

    public function toMail($notifiable): TrackrMailMessage
    {
        $url = rtrim(config('platform.frontend_url'), '/').'/reset-password?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new TrackrMailMessage)->greetingFor($notifiable)
            ->subject('Reset your Trackr password')
            ->line('We received a request to reset the password for your Trackr account.')
            ->action('Reset password', $url)
            ->line("The link expires in {$minutes} minutes.")
            ->reason("You're receiving this because someone asked to reset the password for this account. If it wasn't you, you can ignore this email.");
    }
}
