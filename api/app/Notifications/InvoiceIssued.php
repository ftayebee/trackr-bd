<?php

namespace App\Notifications;

use App\Models\GatewayInvoice;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvoiceIssued extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public GatewayInvoice $invoice)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $invoice = $this->invoice->loadMissing(['plan', 'container', 'workspace']);
        $what = $invoice->container ? "{$invoice->container->name} in {$invoice->workspace->name}" : $invoice->workspace->name;

        return (new MailMessage)
            ->subject("Invoice {$invoice->number}: ".Money::format($invoice->amount_minor, $invoice->currency))
            ->line("Your next {$invoice->interval} of the {$invoice->plan->name} plan for {$what} starts on ".$invoice->period_start->toFormattedDateString().'.')
            ->line('Amount due: '.Money::format($invoice->amount_minor, $invoice->currency).', by '.$invoice->due_at->toFormattedDateString().'.')
            ->action('Pay invoice', rtrim(config('platform.frontend_url'), '/')."/app/billing?invoice={$invoice->id}")
            ->line('If it is not paid by then, the plan stays on for a few grace days and then moves to Free.');
    }
}
