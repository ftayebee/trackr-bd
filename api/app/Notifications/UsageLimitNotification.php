<?php

namespace App\Notifications;

use App\Models\Container;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UsageLimitNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Container $container,
        public string $state,
        public int $percent,
        public CarbonInterface $windowEndsAt,
        public ?CarbonInterface $graceEndsAt = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->container->name;
        $plan = $this->container->plan->name;
        $resets = $this->windowEndsAt->format('j M');
        $url = rtrim(config('platform.frontend_url'), '/').'/app/containers/'.$this->container->id;

        $mail = (new MailMessage)->action('See usage and plans', $url);

        return match ($this->state) {
            'warn_80', 'warn_100' => $mail
                ->subject("{$name} has used {$this->percent}% of its monthly requests")
                ->line("{$name} is at {$this->percent}% of the {$plan} plan's monthly requests. The count resets on {$resets}.")
                ->line('Nothing stops yet. If it keeps growing, consider a bigger plan.'),
            'grace' => $mail
                ->subject("{$name} is over its plan: tracking stops on ".$this->graceEndsAt?->format('j M'))
                ->line("{$name} is at {$this->percent}% of the {$plan} plan's monthly requests.")
                ->line('Tracking continues until '.$this->graceEndsAt?->format('j M H:i').' UTC. Upgrade before then to keep it running; otherwise requests are refused until '.$resets.'.'),
            default => $mail
                ->subject("{$name} is paused: over its monthly requests")
                ->line("{$name} reached {$this->percent}% of the {$plan} plan's monthly requests, so the gateway now refuses its requests.")
                ->line("Nothing is deleted. Upgrade to resume at once, or it resumes by itself on {$resets}."),
        };
    }
}
