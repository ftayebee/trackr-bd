<?php

namespace App\Services\Payments\Gateways;

use App\Services\Payments\GatewayException;
use App\Services\Payments\RedirectGateway;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

/** Shared parts of the Bangladeshi gateways: they charge taka, are paid per period, and read keys from config/payments.php. */
abstract class TakaGateway implements RedirectGateway
{
    /** @return array<string, string> .env name => key under payments.gateways.<key> */
    abstract protected function keys(): array;

    public function currency(): string
    {
        return 'BDT';
    }

    public function renews(): string
    {
        return 'invoice';
    }

    public function sandbox(): bool
    {
        return (bool) $this->config('sandbox', true);
    }

    public function missingKeys(): array
    {
        return array_keys(array_filter($this->keys(), fn ($key) => (string) $this->config($key) === ''));
    }

    protected function config(string $key, mixed $default = null): mixed
    {
        return config("payments.gateways.{$this->key()}.{$key}", $default);
    }

    /** Minor units to the "500.00" string these gateways expect. */
    protected static function major(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }

    /** The JSON body of a response, or a GatewayException naming the gateway and HTTP status. */
    protected function json(Response $response): array
    {
        $body = $response->json();
        // EPS, for one, refuses with a bare JSON string ("Warning: Invalid URL - Domain mismatch. ..."): show it as it is.
        if (is_string($body) && trim($body) !== '') {
            throw new GatewayException("{$this->label()}: ".Str::limit(trim($body), 300));
        }
        if (! is_array($body)) {
            throw new GatewayException("{$this->label()} answered with HTTP {$response->status()} and no data.");
        }

        return $body;
    }
}
