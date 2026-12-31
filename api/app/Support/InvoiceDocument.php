<?php

namespace App\Support;

use App\Models\GatewayInvoice;
use App\Services\Payments\GatewayRegistry;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\File;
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
        // dompdf caches the embedded fonts' metrics here; a fresh server may not have the folder yet.
        File::ensureDirectoryExists((string) config('dompdf.options.font_cache', storage_path('fonts')));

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

    /** Space Grotesk (headings) and Inter (text), the website's faces, as static TTFs: dompdf can't read variable fonts. */
    private const FONTS = [
        ['family' => 'Space Grotesk', 'weight' => 500, 'file' => 'SpaceGrotesk-Medium.ttf'],
        ['family' => 'Space Grotesk', 'weight' => 700, 'file' => 'SpaceGrotesk-Bold.ttf'],
        ['family' => 'Inter', 'weight' => 400, 'file' => 'Inter-Regular.ttf'],
        ['family' => 'Inter', 'weight' => 600, 'file' => 'Inter-SemiBold.ttf'],
        ['family' => 'Inter', 'weight' => 700, 'file' => 'Inter-Bold.ttf'],
    ];

    /** The geometric shapes in the bottom-right corner, in the brand's navy, blues and lime. */
    private const CORNER = '<svg xmlns="http://www.w3.org/2000/svg" width="220" height="150" viewBox="0 0 220 150">'
        .'<polygon points="220,0 220,150 106,150" fill="#0b1530"/>'
        .'<polygon points="220,35 220,150 150,150" fill="#142142"/>'
        .'<polygon points="53,150 132,70 167,150" fill="#344b80"/>'
        .'<polygon points="132,70 220,18 185,106" fill="#6582c7"/>'
        .'<polygon points="0,150 53,106 79,150" fill="#c0cfee"/>'
        .'<polygon points="167,150 202,106 220,150" fill="#a7f101"/>'
        .'<polygon points="185,106 220,18 220,79" fill="#a7f101"/>'
        .'</svg>';

    /** @return list<array{family: string, weight: int, src: string}> */
    private static function fonts(): array
    {
        return array_map(fn (array $font) => [
            'family' => $font['family'],
            'weight' => $font['weight'],
            'src' => 'data:font/truetype;base64,'.base64_encode((string) file_get_contents(resource_path('invoices/fonts/'.$font['file']))),
        ], self::FONTS);
    }

    private static function svg(string $markup): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($markup);
    }

    private static function data(GatewayInvoice $invoice): array
    {
        $invoice->loadMissing(['plan', 'container', 'workspace.billingAccount', 'workspace.owner']);
        $gateways = app(GatewayRegistry::class);
        $method = $invoice->paid_gateway
            ? ($gateways->has($invoice->paid_gateway) ? $gateways->get($invoice->paid_gateway)->label() : strtoupper($invoice->paid_gateway))
            : null;

        $plan = $invoice->plan;
        $frontend = rtrim((string) config('platform.frontend_url'), '/');

        return [
            'invoice' => $invoice,
            'logo' => 'data:image/png;base64,'.base64_encode((string) file_get_contents(resource_path('invoices/logo-light.png'))),
            'fonts' => self::fonts(),
            'corner' => self::svg(self::CORNER),
            'website' => parse_url($frontend, PHP_URL_HOST) ?: 'trackr.bd',
            'payUrl' => "{$frontend}/app/billing?invoice={$invoice->id}",
            'payLabel' => (parse_url($frontend, PHP_URL_HOST) ?: 'trackr.bd').' › Billing',
            'payMethods' => implode(', ', array_map(fn ($key) => $gateways->get($key)->label(), $gateways->enabledFor((string) $invoice->currency))),
            'includes' => $plan ? array_values(array_filter([
                $plan->request_limit ? number_format($plan->request_limit).' requests a month' : null,
                $plan->domain_limit ? $plan->domain_limit.' custom '.($plan->domain_limit === 1 ? 'domain' : 'domains') : null,
                $plan->log_retention_days ? $plan->log_retention_days.' days of request logs' : null,
            ])) : [],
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
            // A coupon takes its discount off the first invoice: the line shows the plan's price, the total what is paid.
            'subtotal' => Money::format($invoice->amount_minor + $invoice->discount_minor, $invoice->currency),
            'discount' => $invoice->discount_minor ? Money::format($invoice->discount_minor, $invoice->currency) : null,
            'period' => $invoice->period_start
                ? $invoice->period_start->toFormattedDateString().($invoice->period_end ? ' to '.$invoice->period_end->toFormattedDateString() : ' onwards')
                : null,
            'billing' => ucfirst(BillingPeriods::label($invoice->interval)),
        ];
    }
}
