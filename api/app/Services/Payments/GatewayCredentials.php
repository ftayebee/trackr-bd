<?php

namespace App\Services\Payments;

use App\Support\Settings;

/**
 * Each payment gateway's own keys, as the admin types them on Billing → Payment gateways.
 *
 * Saved values live in the Settings store (secrets encrypted) as payments.<gateway>.<field>, and are written over
 * the config values the gateways already read, so the gateway code does not change. A value saved here wins over
 * api/.env; removing it puts the .env value back. Applied at app start, after saving, and before each queued job.
 */
class GatewayCredentials
{
    /**
     * @var array<string, array<string, array{label: string, env: string, config: list<string>, secret: bool}>>
     */
    public const FIELDS = [
        'paddle' => [
            'api_key' => ['label' => 'API key', 'env' => 'PADDLE_API_KEY', 'config' => ['services.paddle.api_key', 'cashier.api_key'], 'secret' => true],
            'webhook_secret' => ['label' => 'Webhook secret', 'env' => 'PADDLE_WEBHOOK_SECRET', 'config' => ['services.paddle.webhook_secret', 'cashier.webhook_secret'], 'secret' => true],
            'client_side_token' => ['label' => 'Client-side token', 'env' => 'PADDLE_CLIENT_SIDE_TOKEN', 'config' => ['services.paddle.client_side_token', 'cashier.client_side_token'], 'secret' => false],
        ],
        'stripe' => [
            'secret_key' => ['label' => 'Secret key', 'env' => 'STRIPE_SECRET_KEY', 'config' => ['payments.gateways.stripe.secret_key'], 'secret' => true],
            'webhook_secret' => ['label' => 'Webhook signing secret', 'env' => 'STRIPE_WEBHOOK_SECRET', 'config' => ['payments.gateways.stripe.webhook_secret'], 'secret' => true],
        ],
        'bkash' => [
            'app_key' => ['label' => 'App key', 'env' => 'BKASH_APP_KEY', 'config' => ['payments.gateways.bkash.app_key'], 'secret' => true],
            'app_secret' => ['label' => 'App secret', 'env' => 'BKASH_APP_SECRET', 'config' => ['payments.gateways.bkash.app_secret'], 'secret' => true],
            'username' => ['label' => 'Username', 'env' => 'BKASH_USERNAME', 'config' => ['payments.gateways.bkash.username'], 'secret' => false],
            'password' => ['label' => 'Password', 'env' => 'BKASH_PASSWORD', 'config' => ['payments.gateways.bkash.password'], 'secret' => true],
        ],
        'sslcommerz' => [
            'store_id' => ['label' => 'Store ID', 'env' => 'SSLCOMMERZ_STORE_ID', 'config' => ['payments.gateways.sslcommerz.store_id'], 'secret' => false],
            'store_password' => ['label' => 'Store password', 'env' => 'SSLCOMMERZ_STORE_PASSWORD', 'config' => ['payments.gateways.sslcommerz.store_password'], 'secret' => true],
        ],
        'eps' => [
            'username' => ['label' => 'Username', 'env' => 'EPS_USERNAME', 'config' => ['payments.gateways.eps.username'], 'secret' => false],
            'password' => ['label' => 'Password', 'env' => 'EPS_PASSWORD', 'config' => ['payments.gateways.eps.password'], 'secret' => true],
            'hash_key' => ['label' => 'Hash key', 'env' => 'EPS_HASH_KEY', 'config' => ['payments.gateways.eps.hash_key'], 'secret' => true],
            'merchant_id' => ['label' => 'Merchant ID', 'env' => 'EPS_MERCHANT_ID', 'config' => ['payments.gateways.eps.merchant_id'], 'secret' => false],
            'store_id' => ['label' => 'Store ID', 'env' => 'EPS_STORE_ID', 'config' => ['payments.gateways.eps.store_id'], 'secret' => false],
            'return_base' => ['label' => 'Return address (optional, on the site EPS registered)', 'env' => 'EPS_RETURN_BASE', 'config' => ['payments.gateways.eps.return_base'], 'secret' => false],
        ],
    ];

    /** Where each gateway's sandbox flag lives. Stripe has none: a sk_live_ key is live. */
    public const SANDBOX = [
        'paddle' => ['services.paddle.sandbox', 'cashier.sandbox'],
        'bkash' => ['payments.gateways.bkash.sandbox'],
        'sslcommerz' => ['payments.gateways.sslcommerz.sandbox'],
        'eps' => ['payments.gateways.eps.sandbox'],
    ];

    /** Config values as .env set them, kept the first time a panel value replaces them, so Remove can put them back. */
    private array $original = [];

    /** @return array<string, array{type: string, default: mixed, secret?: bool, managed: bool, rules: array}> Settings registry entries */
    public static function settingDefinitions(): array
    {
        $defs = [];
        foreach (self::FIELDS as $gateway => $fields) {
            foreach ($fields as $name => $field) {
                $defs["payments.{$gateway}.{$name}"] = ['type' => 'string', 'default' => '', 'secret' => $field['secret'], 'managed' => true, 'rules' => ['nullable', 'string', 'max:1000']];
            }
        }
        foreach (array_keys(self::SANDBOX) as $gateway) {
            $defs["payments.{$gateway}.sandbox"] = ['type' => 'bool', 'default' => true, 'managed' => true, 'rules' => ['boolean']];
        }
        // Whether the admin added the gateway to the Payment gateways page. Unset: worked out from what is set up.
        foreach (array_keys(self::FIELDS) as $gateway) {
            $defs["payments.{$gateway}.added"] = ['type' => 'bool', 'default' => false, 'managed' => true, 'rules' => ['boolean']];
        }

        return $defs;
    }

    /** Write every saved value over config; where nothing is saved, the .env value stands (or comes back). */
    public function apply(): void
    {
        foreach (self::FIELDS as $gateway => $fields) {
            foreach ($fields as $name => $field) {
                $value = Settings::get("payments.{$gateway}.{$name}");
                $this->set($field['config'], $value !== '' ? $value : null);
            }
        }
        foreach (self::SANDBOX as $gateway => $paths) {
            $this->set($paths, Settings::has("payments.{$gateway}.sandbox") ? Settings::get("payments.{$gateway}.sandbox") : null);
        }
    }

    /**
     * The form's view of a gateway's fields: whether each is set and where from. A secret gives only its last 4
     * characters (from the panel or .env, so the admin can tell which key is in use); a non-secret saved in the panel
     * is shown in full; a non-secret from .env is not shown.
     *
     * @return list<array{name: string, label: string, env: string, secret: bool, set: bool, source: 'panel'|'env'|null, hint: string, value: string}>
     */
    public function forAdmin(string $gateway): array
    {
        $out = [];
        foreach (self::FIELDS[$gateway] as $name => $field) {
            $saved = Settings::get("payments.{$gateway}.{$name}");
            $current = (string) config($field['config'][0]);
            $source = $saved !== '' ? 'panel' : ($current !== '' ? 'env' : null);
            $out[] = [
                'name' => $name,
                'label' => $field['label'],
                'env' => $field['env'],
                'secret' => $field['secret'],
                'set' => $current !== '',
                'source' => $source,
                'hint' => $field['secret'] && $current !== '' ? substr($current, -4) : '',
                'value' => ! $field['secret'] && $source === 'panel' ? $saved : '',
            ];
        }

        return $out;
    }

    /**
     * @param  list<string>  $envNames  as PaymentGateway::missingKeys() gives them
     * @return list<string> the same fields by their labels
     */
    public static function labels(string $gateway, array $envNames): array
    {
        $byEnv = array_column(self::FIELDS[$gateway] ?? [], 'label', 'env');

        return array_values(array_map(fn ($env) => $byEnv[$env] ?? $env, $envNames));
    }

    /** @param  list<string>  $paths */
    private function set(array $paths, mixed $value): void
    {
        foreach ($paths as $path) {
            if ($value === null) {
                if (array_key_exists($path, $this->original)) {
                    config([$path => $this->original[$path]]);
                    unset($this->original[$path]);
                }

                continue;
            }
            if (! array_key_exists($path, $this->original)) {
                $this->original[$path] = config($path);
            }
            config([$path => $value]);
        }
    }
}
