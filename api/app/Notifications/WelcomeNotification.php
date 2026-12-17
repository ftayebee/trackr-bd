<?php

namespace App\Notifications;

use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use App\Support\MailBranding;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class WelcomeNotification extends Notification implements ShouldQueue
{
    use Queueable, RetriesMail;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        $support = MailBranding::footer()['support'];

        $mail = (new TrackrMailMessage)->greetingFor($notifiable)
            ->subject('Welcome to Trackr')
            ->line('Your account is ready. Getting server-side tracking running takes three steps:')
            ->line('1. Create a container and pick its region.')
            ->line('2. Paste the config string from your GTM server container.')
            ->line('3. Connect your own domain, like data.yoursite.com, with one DNS record.')
            ->action('Open Trackr', rtrim(config('platform.frontend_url'), '/').'/app')
            ->reason("You're receiving this because you just created a Trackr account.");

        // Replies reach a person only when there is a support address (it is the Reply-To).
        return $support ? $mail->line("Stuck on a step? Reply to this email or write to {$support} and we'll help.") : $mail;
    }
}
