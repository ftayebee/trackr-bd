<?php

namespace App\Notifications;

use App\Models\Plan;
use App\Models\Workspace;
use App\Notifications\Concerns\FreePlanLine;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class PlanEndingSoon extends Notification implements ShouldQueue
{
    use FreePlanLine, Queueable, RetriesMail;

    /** @param  'comp'|'cancelled'  $source */
    public function __construct(public Workspace $workspace, public Plan $plan, public CarbonInterface $endsAt, public string $source)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        $name = $this->workspace->name;
        $plan = $this->plan->name;
        $date = $this->endsAt->toFormattedDateString();

        return (new TrackrMailMessage)->greetingFor($notifiable)
            ->subject("{$name}: your {$plan} plan ends on {$date}")
            ->line($this->source === 'comp'
                ? "Your complimentary {$plan} plan for {$name} ends on {$date}."
                : "Your {$plan} plan for {$name} was cancelled and ends on {$date}.")
            ->line("After that, your account moves to the Free plan: {$this->freeLimits()}. Anything over those limits will pause.")
            ->action("Keep {$plan}", rtrim(config('platform.frontend_url'), '/').'/app/billing')
            ->reason("You're receiving this because you're a billing contact for {$name}.");
    }
}
