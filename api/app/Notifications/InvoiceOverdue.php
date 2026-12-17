<?php

namespace App\Notifications;

use App\Models\GatewayInvoice;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class InvoiceOverdue extends Notification implements ShouldQueue
{
    use Queueable, RetriesMail;

    public function __construct(public GatewayInvoice $invoice, public CarbonInterface $graceEndsAt)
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
        $what = $invoice->container ? $invoice->container->name : $invoice->workspace->name;

        return (new TrackrMailMessage)->greetingFor($notifiable)
            ->subject("Invoice {$invoice->number} is overdue")
            ->line("We haven't received payment for the {$invoice->plan->name} plan of {$what}.")
            ->summary([
                'Invoice' => $invoice->number,
                'Amount due' => $amount,
                'Pay by' => $this->graceEndsAt->toFormattedDateString(),
            ])
            ->action('Pay invoice', rtrim(config('platform.frontend_url'), '/')."/app/billing?invoice={$invoice->id}")
            ->line('Pay by '.$this->graceEndsAt->toFormattedDateString().' to keep the plan. After that, the container moves to the Free plan.')
            ->reason("You're receiving this because you're a billing contact for {$invoice->workspace->name}.");
    }
}
