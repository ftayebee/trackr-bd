<?php

namespace App\Notifications;

use App\Models\WorkspaceInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use App\Notifications\Messages\TrackrMailMessage;
use Illuminate\Notifications\Notification;

class WorkspaceInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public WorkspaceInvitation $invitation, public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        $invitation = $this->invitation->loadMissing(['workspace', 'inviter']);
        $workspace = $invitation->workspace->name;
        $url = rtrim(config('platform.frontend_url'), '/').'/invitations/'.$this->token;

        return (new TrackrMailMessage)->greetingFor($notifiable)
            ->subject("You're invited to {$workspace} on Trackr")
            ->line("{$invitation->inviter->name} invited you to join the {$workspace} workspace on Trackr as {$invitation->role}.")
            ->action('Accept invitation', $url)
            ->line('The invitation expires on '.$invitation->expires_at->toFormattedDayDateString().'.')
            ->reason("{$invitation->inviter->name} invited this address. If you weren't expecting it, you can ignore this email.");
    }
}
