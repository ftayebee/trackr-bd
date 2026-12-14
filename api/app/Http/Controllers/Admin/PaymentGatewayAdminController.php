<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GatewaySubscription;
use App\Models\Subscription;
use App\Services\Billing\SubscriptionMapper;
use App\Services\Payments\GatewayCredentials;
use App\Services\Payments\GatewayRegistry;
use App\Services\Payments\PaymentGateway;
use App\Support\AdminAudit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Each payment gateway's keys, sandbox flag and on/off switch. Keys typed here win over api/.env (which stays the
 * fallback); secrets are stored encrypted and never sent back, only their last 4 characters.
 */
class PaymentGatewayAdminController extends Controller
{
    public function __construct(private readonly GatewayRegistry $gateways) {}

    public function index()
    {
        return response()->json(['data' => array_values(array_map(fn (PaymentGateway $g) => $this->row($g), $this->gateways->all()))]);
    }

    public function update(Request $request, string $key)
    {
        abort_unless($this->gateways->has($key), 404);
        $enabled = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $gateway = $this->gateways->get($key);
        if ($enabled && ! $this->gateways->configured($key)) {
            throw ValidationException::withMessages(['enabled' => $this->fillIn($gateway)]);
        }
        if ((bool) Settings::get("payments.{$key}.enabled") !== (bool) $enabled) {
            Settings::put("payments.{$key}.enabled", (bool) $enabled);
            AdminAudit::record($enabled ? 'payment_gateway.enabled' : 'payment_gateway.disabled', null, null, ['gateway' => $key]);
        }

        return response()->json(['data' => $this->row($gateway)]);
    }

    public function test(string $key)
    {
        abort_unless($this->gateways->has($key), 404);
        $gateway = $this->gateways->get($key);
        if ($missing = $gateway->missingKeys()) {
            return response()->json(['ok' => false, 'message' => $this->fillIn($gateway)]);
        }

        try {
            $result = $gateway->testConnection();
        } catch (\Throwable $e) {
            report($e);
            $result = ['ok' => false, 'message' => $this->scrub($key, $e->getMessage())];
        }

        return response()->json($result);
    }

    /** Save a gateway's keys: a blank field keeps what is saved, `clear` removes a saved value (.env then stands). */
    public function credentials(Request $request, string $key)
    {
        abort_unless($this->gateways->has($key), 404);
        $fields = array_keys(GatewayCredentials::FIELDS[$key]);
        $data = $request->validate([
            'values' => ['sometimes', 'array:'.implode(',', $fields)],
            'values.*' => ['nullable', 'string', 'max:1000'],
            'clear' => ['sometimes', 'array'],
            // 'sandbox' in clear: back to the .env mode.
            'clear.*' => ['string', Rule::in(isset(GatewayCredentials::SANDBOX[$key]) ? [...$fields, 'sandbox'] : $fields)],
            'sandbox' => [Rule::prohibitedIf(! isset(GatewayCredentials::SANDBOX[$key])), 'sometimes', 'boolean'],
        ]);

        $settings = [];
        foreach ($data['values'] ?? [] as $name => $value) {
            if (trim((string) $value) !== '') {
                $settings["payments.{$key}.{$name}"] = trim((string) $value);
            }
        }
        foreach ($data['clear'] ?? [] as $name) {
            $settings["payments.{$key}.{$name}"] = ['clear' => true];
        }
        if (array_key_exists('sandbox', $data)) {
            $settings["payments.{$key}.sandbox"] = (bool) $data['sandbox'];
        }

        $changed = Settings::set($settings, $request->user());
        if ($changed) {
            AdminAudit::record('payment_gateway.keys_updated', null, null, [
                'gateway' => $key,
                'fields' => array_values(array_map(fn ($k) => substr($k, strlen("payments.{$key}.")), $changed)),
            ]);
        }

        return response()->json(['data' => $this->row($this->gateways->get($key))]);
    }

    private function fillIn(PaymentGateway $gateway): string
    {
        return 'Fill in: '.implode(', ', GatewayCredentials::labels($gateway->key(), $gateway->missingKeys())).'.';
    }

    private function row(PaymentGateway $gateway): array
    {
        $key = $gateway->key();
        $live = $key === 'paddle'
            ? Subscription::whereIn('status', SubscriptionMapper::LIVE)->count()
            : GatewaySubscription::where('gateway', $key)->whereIn('status', GatewaySubscription::LIVE)->count();

        return [
            'key' => $key,
            'label' => $gateway->label(),
            'currency' => $gateway->currency(),
            'renews' => $gateway->renews(),
            'sandbox' => $gateway->sandbox(),
            'sandbox_source' => isset(GatewayCredentials::SANDBOX[$key]) ? (Settings::has("payments.{$key}.sandbox") ? 'panel' : 'env') : null,
            'configured' => $gateway->missingKeys() === [],
            'missing' => GatewayCredentials::labels($key, $gateway->missingKeys()),
            'fields' => app(GatewayCredentials::class)->forAdmin($key),
            'sandbox_switch' => isset(GatewayCredentials::SANDBOX[$key]),
            // On the API's own host (APP_URL): the web app's proxy, which this page came through, doesn't forward these paths.
            'webhook_url' => match ($key) {
                'paddle' => rtrim((string) config('app.url'), '/').'/paddle/webhook',
                'stripe' => rtrim((string) config('app.url'), '/').'/stripe/webhook',
                default => null,
            },
            'enabled' => $this->gateways->enabled($key),
            'switched_on' => (bool) Settings::get("payments.{$key}.enabled"),
            'live_subscriptions' => $live,
        ];
    }

    /** Never echo a configured key back, whatever the gateway put in its error. */
    private function scrub(string $key, string $message): string
    {
        $secrets = $key === 'paddle'
            ? [config('services.paddle.api_key'), config('services.paddle.webhook_secret')]
            : array_values((array) config("payments.gateways.{$key}", []));
        foreach ($secrets as $secret) {
            if (is_string($secret) && strlen($secret) >= 4) {
                $message = str_replace($secret, '••••', $message);
            }
        }

        return str($message)->limit(300)->toString();
    }
}
