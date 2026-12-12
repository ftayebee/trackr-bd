<?php

namespace App\Services\Payments\Gateways;

use App\Services\Billing\PaddleClient;
use App\Services\Payments\PaymentGateway;

/** Paddle as the registry sees it. Its billing itself stays in Cashier and SubscriptionManager. */
class PaddleGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'paddle';
    }

    public function label(): string
    {
        return 'Paddle';
    }

    public function currency(): string
    {
        return 'USD';
    }

    public function renews(): string
    {
        return 'auto';
    }

    public function missingKeys(): array
    {
        $keys = ['PADDLE_API_KEY' => 'services.paddle.api_key', 'PADDLE_WEBHOOK_SECRET' => 'services.paddle.webhook_secret'];

        return array_keys(array_filter($keys, fn ($config) => (string) config($config) === ''));
    }

    public function sandbox(): bool
    {
        return (bool) config('services.paddle.sandbox');
    }

    public function testConnection(): array
    {
        app(PaddleClient::class)->ping();

        return ['ok' => true, 'message' => 'Paddle accepted the API key.'];
    }
}
