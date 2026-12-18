<?php

namespace App\Notifications;

use App\Models\GatewayInvoice;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use App\Support\BillingPeriods;
use App\Support\InvoiceDocument;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class InvoiceIssued extends Notification implements ShouldQueue
{
    use Queueable, RetriesMail;

    public function __construct(public GatewayInvoice $invoice)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        $invoice = $this->invoice->loadMissing(['plan', 'container', 'workspace']);
        $amount = Money::format($invoice->amount_minor, $invoice->currency);

        return (new TrackrMailMessage)->greetingFor($notifiable)
            ->subject("Invoice {$invoice->number}: {$amount}")
            ->line("Here's the invoice for the next period of your {$invoice->plan->name} plan. Please pay it by ".$invoice->due_at->toFormattedDateString().'.')
            ->summary(array_filter([
                'Invoice' => $invoice->number,
                'Container' => $invoice->container?->name,
                'Plan' => "{$invoice->plan->name} (".BillingPeriods::label($invoice->interval).')',
                'Period' => $invoice->period_start->toFormattedDateString().' to '.$invoice->period_end->toFormattedDateString(),
                'Amount due' => $amount,
                'Due by' => $invoice->due_at->toFormattedDateString(),
            ]))
            ->action('Pay invoice', rtrim(config('platform.frontend_url'), '/')."/app/billing?invoice={$invoice->id}")
            ->line("If it isn't paid by then, the plan stays on for a few grace days and then moves to Free.")
            ->reason("You're receiving this because you're a billing contact for {$invoice->workspace->name}.")
            ->attachData(InvoiceDocument::pdf($invoice), InvoiceDocument::filename($invoice), ['mime' => 'application/pdf']);
    }
}
