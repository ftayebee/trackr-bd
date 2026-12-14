<?php

namespace App\Services\Payments\Gateways;

use App\Models\GatewayPaymentAttempt;
use App\Services\Payments\GatewayException;
use App\Services\Payments\Payer;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** bKash tokenized checkout: grant a token, create a payment, send the customer to bKash, then execute it. */
class BkashGateway extends TakaGateway
{
    public function key(): string
    {
        return 'bkash';
    }

    public function label(): string
    {
        return 'bKash';
    }

    protected function keys(): array
    {
        return ['BKASH_APP_KEY' => 'app_key', 'BKASH_APP_SECRET' => 'app_secret', 'BKASH_USERNAME' => 'username', 'BKASH_PASSWORD' => 'password'];
    }

    public function baseUrl(): string
    {
        return $this->sandbox()
            ? 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout'
            : 'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout';
    }

    public function start(GatewayPaymentAttempt $attempt, Payer $payer, string $returnUrl): string
    {
        $invoice = $attempt->invoice;
        $body = $this->json($this->api()->post('/create', [
            'mode' => '0011',
            'payerReference' => $payer->phone ?: $invoice->number,
            'callbackURL' => $returnUrl,
            'amount' => self::major($invoice->amount_minor),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => $attempt->tran_id,
        ]));
        if (($body['statusCode'] ?? null) !== '0000' || empty($body['bkashURL'])) {
            throw new GatewayException('bKash: '.($body['statusMessage'] ?? 'the payment could not be created.'));
        }
        $attempt->update(['external_id' => $body['paymentID']]);

        return $body['bkashURL'];
    }

    public function verify(GatewayPaymentAttempt $attempt, array $params): VerifiedPayment
    {
        $status = $params['status'] ?? '';
        if ($status === 'cancel') {
            return VerifiedPayment::canceled($params);
        }
        if ($status !== 'success' || ! $attempt->external_id) {
            return VerifiedPayment::failed('bkash_'.($status ?: 'no_status'), $params);
        }

        // Always the payment this attempt created, whatever id came back in the URL.
        $body = $this->json($this->api()->post('/execute', ['paymentID' => $attempt->external_id]));
        if (($body['statusCode'] ?? null) === '2062') {
            $body = $this->json($this->api()->post('/payment/status', ['paymentID' => $attempt->external_id]));
        }
        if (($body['transactionStatus'] ?? null) !== 'Completed') {
            return VerifiedPayment::failed('bkash: '.($body['statusMessage'] ?? $body['transactionStatus'] ?? 'not completed'), $body);
        }

        return new VerifiedPayment('paid', VerifiedPayment::minor($body['amount'] ?? null), $body['currency'] ?? 'BDT', $body['trxID'] ?? null, $body);
    }

    public function testConnection(): array
    {
        Cache::forget($this->tokenKey());
        $this->token();

        return ['ok' => true, 'message' => 'bKash granted a token.'];
    }

    private function api(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())->acceptJson()->asJson()->timeout(30)
            ->withHeaders(['Authorization' => $this->token(), 'X-APP-Key' => (string) $this->config('app_key')]);
    }

    private function token(): string
    {
        return Cache::remember($this->tokenKey(), now()->addMinutes(50), function () {
            $body = $this->json(Http::baseUrl($this->baseUrl())->acceptJson()->asJson()->timeout(30)
                ->withHeaders(['username' => (string) $this->config('username'), 'password' => (string) $this->config('password')])
                ->post('/token/grant', ['app_key' => $this->config('app_key'), 'app_secret' => $this->config('app_secret')]));
            if (empty($body['id_token'])) {
                throw new GatewayException('bKash: '.($body['statusMessage'] ?? $body['msg'] ?? 'the token grant was refused.'));
            }

            return $body['id_token'];
        });
    }

    /** Every key is in the cache key: a login made with keys an admin has since replaced is never reused. */
    private function tokenKey(): string
    {
        $keys = array_map(fn ($k) => (string) $this->config($k), ['app_key', 'app_secret', 'username', 'password']);

        return 'payments:bkash:token:'.hash('sha256', $this->baseUrl().'|'.implode('|', $keys));
    }
}
