<?php

namespace App\Notifications;

use App\Models\WorkspaceInvitation;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class WorkspaceInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable, RetriesMail;

    public function __construct(public WorkspaceInvitation $invitation, public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        $invitation = $this->invitation->loadMissing(['workspace', 'inviter']);
        $workspace = TrackrMailMessage::literal($invitation->workspace->name);
        $inviter = TrackrMailMessage::literal($invitation->inviter->name);
        $url = rtrim(config('platform.frontend_url'), '/').'/invitations/'.$this->token;

        return (new TrackrMailMessage)->greetingFor($notifiable)
            ->subject("You're invited to {$invitation->workspace->name} on Trackr")
            ->line("{$inviter} invited you to join the {$workspace} workspace on Trackr as {$invitation->role}.")
            ->action('Accept invitation', $url)
            ->line('The invitation expires on '.$invitation->expires_at->toFormattedDayDateString().'.')
            ->reason("{$inviter} invited this address. If you weren't expecting it, you can ignore this email.");
    }
}
