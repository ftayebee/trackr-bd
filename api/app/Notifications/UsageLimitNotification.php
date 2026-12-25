<?php

namespace App\Notifications;

use App\Models\Workspace;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** The account's shared monthly requests crossed a warning, grace or block threshold. */
class UsageLimitNotification extends Notification implements ShouldQueue
{
    use Queueable, RetriesMail;

    public function __construct(
        public Workspace $workspace,
        public string $state,
        public int $percent,
        public CarbonInterface $windowEndsAt,
        public ?CarbonInterface $graceEndsAt = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        $name = $this->workspace->name;
        $plan = $this->workspace->plan->name;
        $resets = $this->windowEndsAt->format('j M');
        $url = rtrim(config('platform.frontend_url'), '/').'/app/billing';

        $mail = (new TrackrMailMessage)->greetingFor($notifiable)
            ->action('See usage and plans', $url)
            ->reason("You're receiving this because you manage {$name} on Trackr.");

        return match ($this->state) {
            'warn_80', 'warn_100' => $mail
                ->subject("{$name} has used {$this->percent}% of its monthly requests")
                ->line("Your containers have used {$this->percent}% of the {$plan} plan's monthly requests, which all of them share. The count resets on {$resets}.")
                ->line('Nothing stops yet. If traffic keeps growing, a bigger plan keeps tracking running without a break.'),
            'grace' => $mail
                ->subject("{$name} is over its plan: tracking stops on ".$this->graceEndsAt?->format('j M'))
                ->line("Your containers have used {$this->percent}% of the {$plan} plan's monthly requests.")
                ->line('Tracking continues until '.$this->graceEndsAt?->format('j M, H:i')." UTC. Upgrade before then to keep it running; otherwise requests are refused until {$resets}."),
            default => $mail
                ->subject("{$name} is paused: over its monthly requests")
                ->line("Your containers reached {$this->percent}% of the {$plan} plan's monthly requests, so their tracking requests are now refused.")
                ->line("Nothing is deleted. Upgrade to resume straight away, or it resumes by itself on {$resets}."),
        };
    }
}
