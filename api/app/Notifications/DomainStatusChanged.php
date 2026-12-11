<?php

namespace App\Notifications;

use App\Enums\DomainStatus;
use App\Models\Domain;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DomainStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Domain $domain) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim(config('platform.frontend_url'), '/').'/app/containers/'.$this->domain->container_id;

        if ($this->domain->status === DomainStatus::Active) {
            return (new MailMessage)
                ->subject("{$this->domain->host} is active")
                ->line("Your tracking domain {$this->domain->host} is verified and serving HTTPS.")
                ->action('Open container', $url);
        }

        return (new MailMessage)
            ->subject("{$this->domain->host} could not be verified")
            ->line("We could not verify {$this->domain->host}.")
            ->line($this->domain->status_reason ?? '')
            ->action('See what we found', $url);
    }
}
