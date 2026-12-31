<?php

namespace App\Services\Billing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The Paddle Billing API calls Cashier doesn't make for us: products and prices for plan sync,
 * manual (invoiced) transactions, invoice PDFs, refunds (adjustments) and listing for billing:sync.
 * Every method returns the response's decoded `data` and throws PaddleException otherwise.
 */
class PaddleClient
{
    public static function baseUrl(): string
    {
        return config('services.paddle.sandbox') ? 'https://sandbox-api.paddle.com' : 'https://api.paddle.com';
    }

    public static function configured(): bool
    {
        return (string) config('services.paddle.api_key') !== '';
    }

    public function createProduct(string $name, string $taxCategory = 'saas'): array
    {
        return $this->send('post', '/products', ['name' => $name, 'tax_category' => $taxCategory]);
    }

    public function updateProduct(string $id, array $attrs): array
    {
        return $this->send('patch', "/products/{$id}", $attrs);
    }

    public function createPrice(string $productId, int $amountCents, string $interval, string $description): array
    {
        return $this->send('post', '/prices', [
            'product_id' => $productId,
            'description' => $description,
            'unit_price' => ['amount' => (string) $amountCents, 'currency_code' => 'USD'],
            'billing_cycle' => ['interval' => $interval, 'frequency' => 1],
        ]);
    }

    public function archivePrice(string $id): array
    {
        return $this->send('patch', "/prices/{$id}", ['status' => 'archived']);
    }

    /** A discount a checkout can apply by its id. */
    public function createDiscount(array $body): array
    {
        return $this->send('post', '/discounts', $body);
    }

    public function createCustomer(string $email, ?string $name = null): array
    {
        return $this->send('post', '/customers', array_filter(['email' => $email, 'name' => $name]));
    }

    /** A billing address: Paddle needs one before a transaction can be billed. Country only is enough. */
    public function createAddress(string $customerId, string $countryCode): array
    {
        return $this->send('post', "/customers/{$customerId}/addresses", ['country_code' => strtoupper($countryCode)]);
    }

    public function getCustomer(string $id): array
    {
        return $this->send('get', "/customers/{$id}");
    }

    public function createTransaction(array $body): array
    {
        return $this->send('post', '/transactions', $body);
    }

    public function getTransaction(string $id): array
    {
        return $this->send('get', "/transactions/{$id}");
    }

    public function invoicePdfUrl(string $transactionId): string
    {
        return (string) ($this->send('get', "/transactions/{$transactionId}/invoice")['url'] ?? '');
    }

    public function createAdjustment(array $body): array
    {
        return $this->send('post', '/adjustments', $body);
    }

    public function getSubscription(string $id): array
    {
        return $this->send('get', "/subscriptions/{$id}");
    }

    /** @return list<array> every page */
    public function listSubscriptions(array $query = []): array
    {
        return $this->paginate('/subscriptions', $query);
    }

    /** @return list<array> every page */
    public function listTransactions(array $query = []): array
    {
        return $this->paginate('/transactions', $query);
    }

    private function paginate(string $path, array $query, int $maxPages = 50): array
    {
        $out = [];
        $url = $path;
        for ($page = 0; $page < $maxPages && $url; $page++) {
            $response = $this->request()->get($url, $page === 0 ? $query + ['per_page' => 200] : []);
            $body = $this->decode($response);
            array_push($out, ...($body['data'] ?? []));
            $next = $body['meta']['pagination']['next'] ?? null;
            $url = ($body['meta']['pagination']['has_more'] ?? false) && $next ? $next : null;
        }

        return $out;
    }

    /** A cheap authenticated call, to check the API key works. */
    public function ping(): void
    {
        $this->send('get', '/event-types');
    }

    private function send(string $method, string $path, array $body = []): array
    {
        $response = $method === 'get' ? $this->request()->get($path) : $this->request()->{$method}($path, $body);

        return $this->decode($response)['data'] ?? [];
    }

    private function decode(Response $response): array
    {
        if ($response->failed()) {
            $error = $response->json('error') ?? [];
            throw new PaddleException(
                (string) ($error['detail'] ?? 'Paddle answered '.$response->status().'.'),
                $response->status(),
                $error['code'] ?? null,
            );
        }

        return $response->json() ?? [];
    }

    private function request(): PendingRequest
    {
        if (! self::configured()) {
            throw new PaddleException('Paddle is not configured: set PADDLE_API_KEY in api/.env.');
        }

        return Http::baseUrl(self::baseUrl())
            ->withToken((string) config('services.paddle.api_key'))
            ->acceptJson()
            ->asJson()
            ->timeout(20)
            ->retry(2, 500, fn ($e) => $e instanceof ConnectionException, throw: false);
    }
}
