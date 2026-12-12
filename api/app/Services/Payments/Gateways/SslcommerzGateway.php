<?php

namespace App\Services\Payments\Gateways;

use App\Models\GatewayPaymentAttempt;
use App\Services\Payments\GatewayException;
use App\Services\Payments\Payer;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** SSLCommerz hosted checkout (v4). A payment counts only once the validation API confirms its val_id. */
class SslcommerzGateway extends TakaGateway
{
    public function key(): string
    {
        return 'sslcommerz';
    }

    public function label(): string
    {
        return 'SSLCommerz';
    }

    protected function keys(): array
    {
        return ['SSLCOMMERZ_STORE_ID' => 'store_id', 'SSLCOMMERZ_STORE_PASSWORD' => 'store_password'];
    }

    public function host(): string
    {
        return $this->sandbox() ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com';
    }

    public function start(GatewayPaymentAttempt $attempt, Payer $payer, string $returnUrl): string
    {
        $invoice = $attempt->invoice;
        $body = $this->init([
            'total_amount' => self::major($invoice->amount_minor),
            'tran_id' => $attempt->tran_id,
            'success_url' => $returnUrl,
            'fail_url' => $returnUrl,
            'cancel_url' => $returnUrl,
            'cus_name' => $payer->name,
            'cus_email' => $payer->email,
            'cus_phone' => $payer->phone ?: 'N/A',
            'cus_country' => $payer->country,
            'product_name' => "Trackr {$invoice->plan->name} plan",
        ]);
        $attempt->update(['external_id' => $body['sessionkey'] ?? null]);

        return $body['GatewayPageURL'];
    }

    public function verify(GatewayPaymentAttempt $attempt, array $params): VerifiedPayment
    {
        $valId = (string) ($params['val_id'] ?? '');
        if ($valId === '') {
            return strtoupper((string) ($params['status'] ?? '')) === 'CANCELLED'
                ? VerifiedPayment::canceled($params)
                : VerifiedPayment::failed('sslcommerz_'.strtolower((string) ($params['status'] ?? 'no_val_id')), $params);
        }

        try {
            $response = Http::timeout(30)->get($this->host().'/validator/api/validationserverAPI.php', [
                'val_id' => $valId,
                'store_id' => $this->config('store_id'),
                'store_passwd' => $this->config('store_password'),
                'format' => 'json',
            ]);
        } catch (ConnectionException) {
            // The client's message ends with the full URL, store password included: never pass it on to logs.
            throw new GatewayException('SSLCommerz could not be reached to check the payment. Try again in a minute.');
        }
        $body = $this->json($response);
        if (! in_array($body['status'] ?? null, ['VALID', 'VALIDATED'], true)) {
            return VerifiedPayment::failed('sslcommerz_'.strtolower((string) ($body['status'] ?? 'invalid')), $body);
        }
        if (($body['tran_id'] ?? null) !== $attempt->tran_id) {
            return VerifiedPayment::failed('tran_id_mismatch', $body);
        }

        return new VerifiedPayment('paid', VerifiedPayment::minor($body['amount'] ?? null), $body['currency_type'] ?? $body['currency'] ?? null, $body['bank_tran_id'] ?? null, $body);
    }

    public function testConnection(): array
    {
        $this->init([
            'total_amount' => '10.00', 'tran_id' => 'TEST'.now()->timestamp,
            'success_url' => url('/'), 'fail_url' => url('/'), 'cancel_url' => url('/'),
            'cus_name' => 'Connection test', 'cus_email' => 'test@example.com', 'cus_phone' => '01700000000', 'cus_country' => 'BD',
            'product_name' => 'Connection test',
        ]);

        return ['ok' => true, 'message' => 'SSLCommerz accepted the store credentials.'];
    }

    /** POST the session API; returns its body or throws with SSLCommerz's reason. */
    private function init(array $fields): array
    {
        $body = $this->json(Http::asForm()->timeout(30)->post($this->host().'/gwprocess/v4/api.php', $fields + [
            'store_id' => $this->config('store_id'),
            'store_passwd' => $this->config('store_password'),
            'currency' => 'BDT',
            'ipn_url' => url('payments/ipn/sslcommerz'),
            'cus_add1' => 'N/A',
            'cus_city' => 'N/A',
            'shipping_method' => 'NO',
            'product_category' => 'SaaS',
            'product_profile' => 'non-physical-goods',
        ]));
        if (($body['status'] ?? null) !== 'SUCCESS' || empty($body['GatewayPageURL'])) {
            throw new GatewayException('SSLCommerz: '.($body['failedreason'] ?? 'the payment session could not be created.'));
        }

        return $body;
    }
}
