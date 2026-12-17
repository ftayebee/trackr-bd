<?php

namespace App\Notifications;

use App\Models\Workspace;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class PaymentFailed extends Notification implements ShouldQueue
{
    use Queueable, RetriesMail;

    public function __construct(public Workspace $workspace, public ?string $containerName = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        $url = rtrim(config('platform.frontend_url'), '/').'/app/billing';
        $what = $this->containerName ? "the {$this->containerName} container" : $this->workspace->name;

        return (new TrackrMailMessage)->greetingFor($notifiable)
            ->subject('Payment failed')
            ->error()
            ->line("We couldn't collect the payment for {$what}.")
            ->line("We'll retry the card automatically. To keep your plan, update your payment method. If every retry fails, the container moves to the Free plan.")
            ->action('Update payment method', $url)
            ->reason("You're receiving this because you're a billing contact for {$this->workspace->name}.");
    }
}
