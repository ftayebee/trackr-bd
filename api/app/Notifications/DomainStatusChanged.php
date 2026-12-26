<?php

namespace App\Notifications;

use App\Enums\ContainerStatus;
use App\Enums\DomainStatus;
use App\Models\Container;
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
                ->line("Good news: {$domain->host} is verified and serving HTTPS. {$this->trackingLine($domain->container)}")
                ->action('Open container', $url);
        }

        return $mail
            ->subject("{$domain->host} could not be verified")
            ->line("We couldn't verify {$domain->host}, so it isn't receiving tracking requests yet.")
            ->line($domain->status_reason ? "What we found: {$domain->status_reason}" : 'Check that its DNS record points where the container page says.')
            ->action('See what we found', $url)
            ->line('Once the DNS record is right, check again from the container page.');
    }

    /** Only a running container receives requests; after a region move it is paused until the customer resumes it. */
    private function trackingLine(Container $container): string
    {
        return match ($container->status) {
            ContainerStatus::Running => "Tracking requests sent to it now reach {$container->name}.",
            ContainerStatus::Paused => "{$container->name} is paused, so tracking is off. It starts once you resume {$container->name} from the Containers page.",
            default => "It will receive tracking requests once {$container->name} is running.",
        };
    }
}
