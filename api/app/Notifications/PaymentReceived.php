<?php

namespace App\Notifications;

use App\Models\GatewayInvoice;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentReceived extends Notification implements ShouldQueue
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
            ->subject("Payment received: {$invoice->number}")
            ->line('Thank you. We received '.Money::format($invoice->amount_minor, $invoice->currency)." for {$what}.")
            ->line("Plan: {$invoice->plan->name}, ".$invoice->period_start?->toFormattedDateString().' to '.$invoice->period_end?->toFormattedDateString().'.')
            ->line("Paid with {$invoice->paid_gateway}, reference {$invoice->reference}.")
            ->action('View billing', rtrim(config('platform.frontend_url'), '/').'/app/billing');
    }
}
