<?php

namespace App\Notifications;

use App\Models\Container;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DomainLimitNotification extends Notification implements ShouldQueue
{
    use Queueable;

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

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->container->name;
        $plan = $this->container->plan->name;
        $until = $this->graceUntil?->format('j M Y');
        $allows = "{$plan} includes {$this->limit} custom domain".($this->limit === 1 ? '' : 's');
        $url = rtrim(config('platform.frontend_url'), '/').'/app/containers/'.$this->container->id;
        $mail = (new MailMessage)->action('Manage domains and plan', $url);

        return match ($this->kind) {
            'started' => $mail
                ->subject("{$name} has more custom domains than its plan allows")
                ->line("{$name} has {$this->domains} custom domains; {$allows}.")
                ->line("All of them keep working until {$until}. After that, only the oldest {$this->limit} stay connected. Upgrade or remove domains before then."),
            'reminder' => $mail
                ->subject("3 days left: extra custom domains on {$name} stop on {$until}")
                ->line("{$name} still has {$this->domains} custom domains; {$allows}.")
                ->line("On {$until} the newest ones stop receiving traffic. Upgrade or remove domains to keep the ones you need."),
            default => $mail
                ->subject("Extra custom domains on {$name} are disconnected")
                ->line("{$allows}, so the newest domains on {$name} no longer receive traffic. Nothing is deleted.")
                ->line('Upgrade, or remove other domains, and they reconnect at once.'),
        };
    }
}
