<?php

namespace App\Services\Payments;

use App\Support\Settings;

/** Every payment gateway, in display order, and whether the admin has it switched on. */
class GatewayRegistry
{
    /** @var array<string, class-string<PaymentGateway>> */
    public const DRIVERS = [
        'paddle' => Gateways\PaddleGateway::class,
        'stripe' => Gateways\StripeGateway::class,
        'bkash' => Gateways\BkashGateway::class,
        'sslcommerz' => Gateways\SslcommerzGateway::class,
        'eps' => Gateways\EpsGateway::class,
    ];

    /** @var array<string, PaymentGateway> */
    private array $instances = [];

    /** @return array<string, PaymentGateway> */
    public function all(): array
    {
        foreach (array_keys(self::DRIVERS) as $key) {
            $this->get($key);
        }

        return $this->instances;
    }

    public function get(string $key): PaymentGateway
    {
        $class = self::DRIVERS[$key] ?? throw new GatewayException("Unknown payment gateway: {$key}");

        return $this->instances[$key] ??= app($class);
    }

    public function has(string $key): bool
    {
        return isset(self::DRIVERS[$key]);
    }

    public function configured(string $key): bool
    {
        return $this->get($key)->missingKeys() === [];
    }

    /** Switched on by the admin and has every key it needs. */
    public function enabled(string $key): bool
    {
        return $this->has($key) && Settings::get("payments.{$key}.enabled") && $this->configured($key);
    }

    /** @return list<string> */
    public function enabledFor(string $currency): array
    {
        return array_values(array_filter(
            array_keys(self::DRIVERS),
            fn ($key) => $this->get($key)->currency() === $currency && $this->enabled($key),
        ));
    }

    public function redirect(string $key): RedirectGateway
    {
        $gateway = $this->get($key);
        if (! $gateway instanceof RedirectGateway) {
            throw new GatewayException("{$gateway->label()} does not take one-off payments.");
        }

        return $gateway;
    }
}
