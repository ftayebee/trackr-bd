<?php

namespace App\Notifications;

use App\Models\WorkspaceInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WorkspaceInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public WorkspaceInvitation $invitation, public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $workspace = $this->invitation->workspace->name;
        $url = rtrim(config('platform.frontend_url'), '/').'/invitations/'.$this->token;

        return (new MailMessage)
            ->subject("You're invited to {$workspace}")
            ->line("{$this->invitation->inviter->name} invited you to the {$workspace} workspace as {$this->invitation->role}.")
            ->action('Accept invitation', $url)
            ->line('The invitation expires on '.$this->invitation->expires_at->toFormattedDayDateString().'.');
    }
}
