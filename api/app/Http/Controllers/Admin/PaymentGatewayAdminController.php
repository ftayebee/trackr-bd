<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GatewaySubscription;
use App\Models\Subscription;
use App\Services\Billing\SubscriptionMapper;
use App\Services\Payments\GatewayRegistry;
use App\Services\Payments\PaymentGateway;
use App\Support\AdminAudit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The on/off switches for each payment gateway. Keys live in api/.env and are never shown or edited here. */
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
            throw ValidationException::withMessages(['enabled' => 'Add the keys in api/.env first: '.implode(', ', $gateway->missingKeys()).'.']);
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
            return response()->json(['ok' => false, 'message' => 'Add the keys in api/.env first: '.implode(', ', $missing).'.']);
        }

        try {
            $result = $gateway->testConnection();
        } catch (\Throwable $e) {
            report($e);
            $result = ['ok' => false, 'message' => $this->scrub($key, $e->getMessage())];
        }

        return response()->json($result);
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
            'configured' => $gateway->missingKeys() === [],
            'missing' => $gateway->missingKeys(),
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
