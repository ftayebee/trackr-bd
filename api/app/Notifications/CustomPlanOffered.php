<?php

namespace App\Notifications;

use App\Models\Plan;
use App\Models\Workspace;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** A custom plan is ready: it now shows in the customer's plan picker. */
class CustomPlanOffered extends Notification implements ShouldQueue
{
    use Queueable, RetriesMail;

    public function __construct(public Plan $plan, public Workspace $workspace)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        $p = $this->plan;
        $limits = number_format($p->request_limit).' requests a month, '.$p->domain_limit.' custom '.($p->domain_limit === 1 ? 'domain' : 'domains')
            .($p->log_retention_days ? ", {$p->log_retention_days} days of request logs" : '');
        $price = $p->price_bdt_month ? ' for ৳'.number_format($p->price_bdt_month / 100).' a month' : '';

        return (new TrackrMailMessage)->greetingFor($notifiable)
            ->subject("Your custom plan is ready: {$p->name}")
            ->line("We've set up the {$p->name} plan for {$this->workspace->name}: {$limits}{$price}.")
            ->line('Open a container, choose Upgrade, and pick it from the plan list. Only your account can see it.')
            ->action('Choose your plan', rtrim(config('platform.frontend_url'), '/').'/app')
            ->reason("You're receiving this because you're a billing contact for {$this->workspace->name}.");
    }
}
