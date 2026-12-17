<?php

namespace App\Notifications;

use App\Models\Container;
use App\Notifications\Concerns\FreePlanLine;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class MovedToFree extends Notification implements ShouldQueue
{
    use FreePlanLine, Queueable, RetriesMail;

    /** @param  'comp_expired'|'unpaid'|'subscription_ended'  $reason */
    public function __construct(public Container $container, public string $reason)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        $container = $this->container->loadMissing('workspace');

        return (new TrackrMailMessage)->greetingFor($notifiable)
            ->subject("{$container->name} is now on the Free plan")
            ->line(match ($this->reason) {
                'comp_expired' => 'Your complimentary plan ended.',
                'unpaid' => "We didn't receive payment in time.",
                default => 'Your subscription ended.',
            })
            ->line("{$container->name} is now on the Free plan: {$this->freeLimits()}. Anything over those limits will pause.")
            ->line('Separate emails about domain or usage limits may also arrive.')
            ->action('Upgrade again', rtrim(config('platform.frontend_url'), '/').'/app/billing')
            ->reason("You're receiving this because you're a billing contact for {$container->workspace->name}.");
    }
}
