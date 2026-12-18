<?php

namespace App\Notifications;

use App\Models\GatewayInvoice;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use App\Support\InvoiceDocument;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class PaymentReceived extends Notification implements ShouldQueue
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
            ->subject("Payment received: {$invoice->number}")
            ->line("Thank you. We've received your payment of {$amount}. This email is your receipt.")
            ->summary(array_filter([
                'Invoice' => $invoice->number,
                'Container' => $invoice->container?->name,
                'Plan' => $invoice->plan->name,
                'Period' => $invoice->period_start?->toFormattedDateString().' to '.$invoice->period_end?->toFormattedDateString(),
                'Amount paid' => $amount,
                'Paid with' => $invoice->paid_gateway ? ucfirst($invoice->paid_gateway) : null,
                'Reference' => $invoice->reference,
            ]))
            ->action('View billing', rtrim(config('platform.frontend_url'), '/').'/app/billing')
            ->reason("You're receiving this because you're a billing contact for {$invoice->workspace->name}.")
            ->attachData(InvoiceDocument::pdf($invoice), InvoiceDocument::filename($invoice), ['mime' => 'application/pdf']);
    }
}
