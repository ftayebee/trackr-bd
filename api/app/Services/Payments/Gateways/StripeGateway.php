<?php

namespace App\Services\Payments\Gateways;

use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Services\Payments\GatewayException;
use App\Services\Payments\PaymentGateway;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Stripe Billing: real subscriptions started from Checkout; Stripe renews and reports through signed webhooks. */
class StripeGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'stripe';
    }

    public function label(): string
    {
        return 'Stripe';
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
        $keys = ['STRIPE_SECRET_KEY' => 'secret_key', 'STRIPE_WEBHOOK_SECRET' => 'webhook_secret'];

        return array_keys(array_filter($keys, fn ($key) => (string) config("payments.gateways.stripe.{$key}") === ''));
    }

    public function sandbox(): bool
    {
        return ! str_starts_with((string) config('payments.gateways.stripe.secret_key'), 'sk_live_');
    }

    public function testConnection(): array
    {
        $this->send('get', '/balance');

        return ['ok' => true, 'message' => 'Stripe accepted the secret key.'];
    }

    /** $coupon is a Stripe coupon id (createOneTimeCoupon) to take off the first invoice. */
    public function checkout(GatewaySubscription $sub, string $email, string $successUrl, string $cancelUrl, ?string $coupon = null): string
    {
        $meta = ['gateway_subscription_id' => (string) $sub->id, 'workspace_id' => (string) $sub->workspace_id];
        $session = $this->send('post', '/checkout/sessions', [
            'mode' => 'subscription',
            'customer_email' => $email,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'line_items' => [['quantity' => 1, 'price_data' => $this->priceData($sub->plan, $sub->interval, $sub->amount_minor)]],
            'metadata' => $meta,
            'subscription_data' => ['metadata' => $meta],
            ...($coupon ? ['discounts' => [['coupon' => $coupon]]] : []),
        ]);

        return $session['url'] ?? throw new GatewayException('Stripe: no checkout URL came back.');
    }

    /** A Stripe coupon for one checkout: an amount off the first invoice only, usable once and within a day. */
    public function createOneTimeCoupon(string $code, int $amountOffMinor): string
    {
        return $this->send('post', '/coupons', [
            'name' => "Coupon {$code}",
            'amount_off' => $amountOffMinor,
            'currency' => 'usd',
            'duration' => 'once',
            'max_redemptions' => 1,
            'redeem_by' => now()->addDay()->timestamp,
        ])['id'] ?? throw new GatewayException('Stripe: the coupon could not be created.');
    }

    public function retrieve(string $subscriptionId): array
    {
        return $this->send('get', "/subscriptions/{$subscriptionId}");
    }

    /** Move the subscription to another plan or interval now, prorated. */
    public function changePrice(GatewaySubscription $sub, Plan $plan, string $interval, int $amountMinor): array
    {
        return $this->send('post', "/subscriptions/{$sub->external_id}", [
            'items' => [['id' => $sub->external_item_id, 'price_data' => $this->priceData($plan, $interval, $amountMinor)]],
            'proration_behavior' => 'create_prorations',
        ]);
    }

    public function setCancelAtPeriodEnd(string $subscriptionId, bool $cancel): array
    {
        return $this->send('post', "/subscriptions/{$subscriptionId}", ['cancel_at_period_end' => $cancel ? 'true' : 'false']);
    }

    public function cancelNow(string $subscriptionId): void
    {
        $this->send('delete', "/subscriptions/{$subscriptionId}");
    }

    public function portalUrl(string $customerId, string $returnUrl): string
    {
        return $this->send('post', '/billing_portal/sessions', ['customer' => $customerId, 'return_url' => $returnUrl])['url'] ?? '';
    }

    /** Stripe-Signature: t=<unix>,v1=<hex hmac-sha256 of "t.payload">; any v1 may match; at most $tolerance seconds old. */
    public static function verifySignature(string $payload, ?string $header, string $secret, int $tolerance = 300): bool
    {
        if (! $header || $secret === '') {
            return false;
        }
        $time = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't') {
                $time = (int) $v;
            } elseif ($k === 'v1') {
                $signatures[] = $v;
            }
        }
        if (! $time || abs(time() - $time) > $tolerance) {
            return false;
        }
        $expected = hash_hmac('sha256', "{$time}.{$payload}", $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    private function priceData(Plan $plan, string $interval, int $amountMinor): array
    {
        return [
            'currency' => 'usd',
            'unit_amount' => $amountMinor,
            'recurring' => ['interval' => $interval],
            'product' => $this->productFor($plan),
        ];
    }

    /** One Stripe product per plan, created on first use. */
    private function productFor(Plan $plan): string
    {
        $key = 'payments:stripe:product:'.md5((string) config('payments.gateways.stripe.secret_key')).":{$plan->code}";

        return Cache::rememberForever($key, fn () => $this->send('post', '/products', [
            'name' => "Trackr {$plan->name}", 'metadata' => ['plan' => $plan->code],
        ])['id']);
    }

    private function send(string $method, string $path, array $body = []): array
    {
        /** @var Response $response */
        $response = $this->http()->{$method}($path, $body);
        $json = $response->json();
        if ($response->failed() || ! is_array($json)) {
            throw new GatewayException('Stripe: '.($json['error']['message'] ?? "HTTP {$response->status()}"));
        }

        return $json;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl('https://api.stripe.com/v1')->asForm()->acceptJson()->timeout(30)
            ->withToken((string) config('payments.gateways.stripe.secret_key'))
            ->withHeaders(['Stripe-Version' => '2024-06-20']);
    }
}
