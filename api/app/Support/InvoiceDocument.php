<?php

namespace App\Support;

use App\Models\GatewayInvoice;
use App\Services\Payments\GatewayRegistry;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Notifications\Messages\MailMessage;
use Throwable;

/**
 * A gateway invoice as a document: one Blade view renders the in-app page, the PDF download and the
 * email attachment, so the three can't disagree. Amounts read "BDT 999.00", so no font needs the taka sign.
 */
class InvoiceDocument
{
    public static function html(GatewayInvoice $invoice): string
    {
        return view('invoices.document', self::data($invoice))->render();
    }

    /** The PDF's bytes. The logo is embedded, so dompdf never fetches anything. */
    public static function pdf(GatewayInvoice $invoice): string
    {
        return Pdf::loadHTML(self::html($invoice))
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true, 'defaultFont' => 'DejaVu Sans'])
            ->output();
    }

    /**
     * Adds the PDF to a billing email. A PDF that won't render is reported and left off: the email
     * (the pay link, the receipt) matters more than its attachment, and a retry wouldn't fix it.
     */
    public static function attachTo(MailMessage $mail, GatewayInvoice $invoice): MailMessage
    {
        try {
            return $mail->attachData(self::pdf($invoice), self::filename($invoice), ['mime' => 'application/pdf']);
        } catch (Throwable $e) {
            report($e);

            return $mail;
        }
    }

    public static function filename(GatewayInvoice $invoice): string
    {
        return ($invoice->number ?: 'invoice-'.$invoice->id).'.pdf';
    }

    private static function data(GatewayInvoice $invoice): array
    {
        $invoice->loadMissing(['plan', 'container', 'workspace.billingAccount', 'workspace.owner']);
        $gateways = app(GatewayRegistry::class);
        $method = $invoice->paid_gateway
            ? ($gateways->has($invoice->paid_gateway) ? $gateways->get($invoice->paid_gateway)->label() : strtoupper($invoice->paid_gateway))
            : null;

        return [
            'invoice' => $invoice,
            'logo' => 'data:image/png;base64,'.base64_encode((string) file_get_contents(resource_path('invoices/logo.png'))),
            'seller' => [
                'name' => Settings::get('company.legal_name') ?: 'Trackr',
                'address' => Settings::get('company.address'),
                'email' => Settings::get('company.support_email'),
                'tax_id' => Settings::get('company.tax_id'),
            ],
            'billedTo' => ['name' => $invoice->workspace?->name, 'email' => $invoice->workspace?->billingEmail()],
            'paid' => in_array($invoice->status, ['paid', 'paid_late'], true),
            'method' => $method,
            'amount' => Money::format($invoice->amount_minor, $invoice->currency),
            'period' => $invoice->period_start
                ? $invoice->period_start->toFormattedDateString().($invoice->period_end ? ' to '.$invoice->period_end->toFormattedDateString() : ' onwards')
                : null,
            'billing' => ucfirst(BillingPeriods::label($invoice->interval)),
        ];
    }
}
