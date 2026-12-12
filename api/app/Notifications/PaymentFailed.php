<?php

namespace App\Notifications;

use App\Models\Workspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentFailed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Workspace $workspace, public ?string $containerName = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim(config('platform.frontend_url'), '/').'/app/billing';
        $what = $this->containerName ? "the {$this->containerName} container in {$this->workspace->name}" : $this->workspace->name;

        return (new MailMessage)
            ->subject('Payment failed')
            ->line("We could not collect the payment for {$what}.")
            ->line('Paddle will retry the card. Update your payment method to keep your plan; if every retry fails, the container moves to the Free plan.')
            ->action('Update payment method', $url);
    }
}
