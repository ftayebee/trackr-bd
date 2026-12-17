<?php

namespace App\Notifications;

use App\Enums\DomainStatus;
use App\Models\Domain;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class DomainStatusChanged extends Notification implements ShouldQueue
{
    use Queueable, RetriesMail;

    public function __construct(public Domain $domain) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        $domain = $this->domain->loadMissing('container');
        $url = rtrim(config('platform.frontend_url'), '/').'/app/containers/'.$domain->container_id;
        $mail = (new TrackrMailMessage)->greetingFor($notifiable)
            ->reason("You're receiving this because you manage {$domain->container->name} on Trackr.");

        if ($domain->status === DomainStatus::Active) {
            return $mail
                ->subject("{$domain->host} is active")
                ->line("Good news: {$domain->host} is verified and serving HTTPS. Tracking requests sent to it now reach {$domain->container->name}.")
                ->action('Open container', $url);
        }

        return $mail
            ->subject("{$domain->host} could not be verified")
            ->line("We couldn't verify {$domain->host}, so it isn't receiving tracking requests yet.")
            ->line($domain->status_reason ? "What we found: {$domain->status_reason}" : 'Check that its DNS record points where the container page says.')
            ->action('See what we found', $url)
            ->line('Once the DNS record is right, check again from the container page.');
    }
}
