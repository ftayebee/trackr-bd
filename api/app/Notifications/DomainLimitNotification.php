<?php

namespace App\Notifications;

use App\Models\Container;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class DomainLimitNotification extends Notification implements ShouldQueue
{
    use Queueable, RetriesMail;

    /** @param  'started'|'reminder'|'ended'  $kind */
    public function __construct(
        public Container $container,
        public string $kind,
        public int $domains,
        public int $limit,
        public ?CarbonInterface $graceUntil,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        $name = $this->container->name;
        $plan = $this->container->plan->name;
        $until = $this->graceUntil?->format('j M Y');
        $allows = "The {$plan} plan includes {$this->limit} custom domain".($this->limit === 1 ? '' : 's');
        $url = rtrim(config('platform.frontend_url'), '/').'/app/containers/'.$this->container->id;
        $mail = (new TrackrMailMessage)->greetingFor($notifiable)
            ->action('Manage domains and plan', $url)
            ->reason("You're receiving this because you manage {$name} on Trackr.");

        return match ($this->kind) {
            'started' => $mail
                ->subject("{$name} has more custom domains than its plan allows")
                ->line("{$name} has {$this->domains} custom domains. {$allows}.")
                ->line("All of them keep working until {$until}. After that, only the oldest {$this->limit} stay connected, so upgrade or remove domains before then."),
            'reminder' => $mail
                ->subject("3 days left: extra custom domains on {$name} stop on {$until}")
                ->line("{$name} still has {$this->domains} custom domains. {$allows}.")
                ->line("On {$until} the newest ones stop receiving traffic. Upgrade or remove domains to keep the ones you need."),
            default => $mail
                ->subject("Extra custom domains on {$name} are disconnected")
                ->line("{$allows}, so the newest custom domains on {$name} no longer receive traffic. Nothing is deleted.")
                ->line('Upgrade, or remove other domains, and they reconnect straight away.'),
        };
    }
}
