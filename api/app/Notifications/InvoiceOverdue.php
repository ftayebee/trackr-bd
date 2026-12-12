<?php

namespace App\Notifications;

use App\Models\GatewayInvoice;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvoiceOverdue extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public GatewayInvoice $invoice, public CarbonInterface $graceEndsAt)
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
            ->subject("Invoice {$invoice->number} is overdue")
            ->line('We have not received '.Money::format($invoice->amount_minor, $invoice->currency)." for the {$invoice->plan->name} plan of {$what}.")
            ->line('Pay by '.$this->graceEndsAt->toFormattedDateString().' to keep the plan; after that the container moves to the Free plan.')
            ->action('Pay invoice', rtrim(config('platform.frontend_url'), '/')."/app/billing?invoice={$invoice->id}");
    }
}
