<?php

namespace App\Services\Payments\Gateways;

use App\Models\GatewayPaymentAttempt;
use App\Services\Payments\GatewayException;
use App\Services\Payments\Payer;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * EPS (Easy Payment System, eps.com.bd). Each call carries an x-hash: HMAC-SHA512 with the merchant's
 * hash key, base64, over the username (token) or the merchant transaction id (payment calls), as in
 * EPS's official EPS_Laravel package.
 */
class EpsGateway extends TakaGateway
{
    public function key(): string
    {
        return 'eps';
    }

    public function label(): string
    {
        return 'EPS';
    }

    protected function keys(): array
    {
        return [
            'EPS_USERNAME' => 'username', 'EPS_PASSWORD' => 'password', 'EPS_HASH_KEY' => 'hash_key',
            'EPS_MERCHANT_ID' => 'merchant_id', 'EPS_STORE_ID' => 'store_id',
        ];
    }

    public function baseUrl(): string
    {
        return $this->sandbox() ? 'https://sandboxpgapi.eps.com.bd' : 'https://pgapi.eps.com.bd';
    }

    public static function hash(string $data, string $key): string
    {
        return base64_encode(hash_hmac('sha512', $data, $key, true));
    }

    public function start(GatewayPaymentAttempt $attempt, Payer $payer, string $returnUrl): string
    {
        $invoice = $attempt->invoice;
        $returnUrl = $this->throughRegisteredSite($returnUrl);
        $body = $this->json($this->api($attempt->tran_id)->post('/v1/EPSEngine/InitializeEPS', [
            'merchantId' => $this->config('merchant_id'),
            'storeId' => $this->config('store_id'),
            'CustomerOrderId' => $invoice->number,
            'merchantTransactionId' => $attempt->tran_id,
            'transactionTypeId' => 1,
            'totalAmount' => round($invoice->amount_minor / 100, 2),
            'successUrl' => $returnUrl,
            'failUrl' => $returnUrl,
            'cancelUrl' => $returnUrl,
            'customerName' => $payer->name,
            'customerEmail' => $payer->email,
            'customerAddress' => 'N/A',
            'customerCity' => 'Dhaka',
            'customerState' => 'Dhaka',
            'customerPostcode' => '1000',
            'customerCountry' => $payer->country,
            'customerPhone' => $payer->phone ?: 'N/A',
            'productName' => "Trackr {$invoice->plan->name} plan",
            'productProfile' => 'general',
            'productCategory' => 'SaaS',
        ]));
        if (empty($body['RedirectURL'])) {
            throw new GatewayException('EPS: '.($body['ErrorMessage'] ?: 'the payment could not be started.'));
        }
        $attempt->update(['external_id' => $body['TransactionId'] ?? null]);

        return $body['RedirectURL'];
    }

    /** Always asks EPS: what came back in the browser (Status=Success) is never trusted. */
    public function verify(GatewayPaymentAttempt $attempt, array $params): VerifiedPayment
    {
        $body = $this->json($this->api($attempt->tran_id)
            ->get('/v1/EPSEngine/CheckMerchantTransactionStatus?merchantTransactionId='.urlencode($attempt->tran_id)));
        $data = is_array($body['data'] ?? null) ? $body['data'] : $body;
        $status = strtoupper((string) ($data['Status'] ?? $data['status'] ?? $data['transactionStatus'] ?? ''));
        $tranId = $data['MerchantTransactionId'] ?? $data['merchantTransactionId'] ?? null;

        if ($tranId !== null && $tranId !== $attempt->tran_id) {
            return VerifiedPayment::failed('tran_id_mismatch', $body);
        }
        if ($status === 'SUCCESS') {
            $amount = $data['TotalAmount'] ?? $data['totalAmount'] ?? $data['Amount'] ?? null;
            $reference = $data['EpsTransactionId'] ?? $data['EPSTransactionId'] ?? $data['TransactionId'] ?? null;

            return new VerifiedPayment('paid', VerifiedPayment::minor($amount), 'BDT', $reference, $body);
        }
        if (str_starts_with($status, 'CANCEL')) {
            return VerifiedPayment::canceled($body);
        }

        return VerifiedPayment::failed('eps_'.strtolower($status ?: 'unknown'), $body);
    }

    public function testConnection(): array
    {
        Cache::forget($this->tokenKey());
        $this->token();

        return ['ok' => true, 'message' => 'EPS issued a token.'];
    }

    /** The same path and query on the return address set for EPS, if one is set; otherwise the URL as it is. */
    private function throughRegisteredSite(string $url): string
    {
        $base = trim((string) $this->config('return_base'));
        if ($base === '') {
            return $url;
        }
        if (! preg_match('#^https?://#i', $base)) {
            $base = 'https://'.$base;
        }
        $host = parse_url($base, PHP_URL_HOST);
        if (! $host) {
            return $url;
        }
        $origin = (parse_url($base, PHP_URL_SCHEME) ?: 'https').'://'.$host.(($port = parse_url($base, PHP_URL_PORT)) ? ":{$port}" : '');
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $query = parse_url($url, PHP_URL_QUERY);

        return $origin.$path.($query !== null && $query !== '' ? "?{$query}" : '');
    }

    private function api(string $tranId): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())->acceptJson()->asJson()->timeout(30)->withToken($this->token())
            ->withHeaders(['x-hash' => self::hash($tranId, (string) $this->config('hash_key'))]);
    }

    private function token(): string
    {
        return Cache::remember($this->tokenKey(), now()->addMinutes(50), function () {
            $username = (string) $this->config('username');
            $body = $this->json(Http::baseUrl($this->baseUrl())->acceptJson()->asJson()->timeout(30)
                ->withHeaders(['x-hash' => self::hash($username, (string) $this->config('hash_key'))])
                ->post('/v1/Auth/GetToken', ['userName' => $username, 'password' => $this->config('password')]));
            if (empty($body['token'])) {
                throw new GatewayException('EPS: '.($body['errorMessage'] ?? $body['ErrorMessage'] ?? 'the token request was refused.'));
            }

            return $body['token'];
        });
    }

    /** Every credential is in the cache key: a token got with keys an admin has since replaced is never reused. */
    private function tokenKey(): string
    {
        $keys = array_map(fn ($k) => (string) $this->config($k), ['username', 'password', 'hash_key']);

        return 'payments:eps:token:'.hash('sha256', $this->baseUrl().'|'.implode('|', $keys));
    }
}
