<?php

namespace App\Notifications;

use App\Models\CustomerInvite;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use App\Support\BillingPeriods;
use App\Support\InvoiceDocument;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** An admin set up a Trackr account on a plan: choose a password, then pay the attached invoice. */
class CustomerInvitation extends Notification implements ShouldQueue
{
    use Queueable, RetriesMail;

    public function __construct(public CustomerInvite $invite, public string $token)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        $invite = $this->invite->loadMissing(['plan', 'workspace', 'invoice']);
        $invoice = $invite->invoice;
        $plan = $invite->plan;
        $amount = $invoice ? Money::format($invoice->amount_minor, $invoice->currency) : null;

        $mail = (new TrackrMailMessage)->greetingFor($notifiable)
            ->subject("Your Trackr account is ready: {$plan->name} plan")
            ->line("We've set up a Trackr account for you on the {$plan->name} plan: server-side Google Tag Manager on your own domain.");
        if ($invite->message) {
            $mail->line(TrackrMailMessage::literal($invite->message));
        }
        $mail->summary(array_filter([
            'Account' => $notifiable->email,
            'Plan' => "{$plan->name} (".BillingPeriods::label($invite->interval).')',
            'Invoice' => $invoice?->number,
            'Amount due' => $amount,
            'Due by' => $invoice?->due_at?->toFormattedDateString(),
        ]))
            ->action('Set up your account', rtrim(config('platform.frontend_url'), '/').'/welcome/'.$this->token)
            ->line('Choose a password, then pay the invoice (attached as a PDF) from your Billing page. Your plan starts as soon as it is paid.')
            ->line('This link works until '.$invite->expires_at->toFormattedDateString().'.')
            ->reason("You're receiving this because the Trackr team set up an account for this address. If you weren't expecting it, you can ignore this email.");

        return $invoice ? InvoiceDocument::attachTo($mail, $invoice) : $mail;
    }
}
