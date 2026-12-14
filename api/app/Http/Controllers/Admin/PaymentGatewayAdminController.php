<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\GatewayPaymentAttempt;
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
        if ($enabled && ! $this->added($key, $this->liveSubscriptions($key))) {
            throw ValidationException::withMessages(['enabled' => "Add {$gateway->label()} first."]);
        }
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

        $settings["payments.{$key}.added"] = true; // saving the Add form (or editing keys) puts it on the page
        if (! Settings::has("payments.{$key}.enabled")) {
            // Never switched either way (Paddle's default is on): it goes live only when the admin switches it on.
            $settings["payments.{$key}.enabled"] = false;
        }

        $changed = array_map(fn ($k) => substr($k, strlen("payments.{$key}.")), Settings::set($settings, $request->user()));
        if (in_array('added', $changed, true)) {
            AdminAudit::record('payment_gateway.added', null, null, ['gateway' => $key]);
        }
        if ($fields = array_values(array_diff($changed, ['added', 'enabled']))) {
            AdminAudit::record('payment_gateway.keys_updated', null, null, ['gateway' => $key, 'fields' => $fields]);
        }

        return response()->json(['data' => $this->row($this->gateways->get($key))]);
    }

    /**
     * Take a gateway off the page: its panel keys and mode go (.env stays, but is not used while it is off), it is
     * switched off, and it stays hidden until added again. Refused while customers pay with it, or while a payment
     * started with it may still complete (its return or webhook needs the keys to be recorded).
     */
    public function destroy(Request $request, string $key)
    {
        abort_unless($this->gateways->has($key), 404);
        $gateway = $this->gateways->get($key);
        $live = $this->liveSubscriptions($key);
        if ($live) {
            throw ValidationException::withMessages(['gateway' => "{$gateway->label()} has {$live} live ".str('subscription')->plural($live)
                .'. It can be removed once none are left; until then, switch it off to stop new payments.']);
        }
        if ($this->paymentInFlight($key)) {
            throw ValidationException::withMessages(['gateway' => "A payment with {$gateway->label()} started in the last 24 hours may still complete, "
                .'and it needs these keys to be recorded. Switch it off now to stop new payments, and remove it tomorrow.']);
        }
        if (! $this->added($key, $live)) {
            return response()->json(['data' => $this->row($gateway)]); // not on the page: nothing to remove
        }
        $wasOn = (bool) Settings::get("payments.{$key}.enabled");

        $settings = ["payments.{$key}.enabled" => false, "payments.{$key}.added" => false];
        foreach (array_keys(GatewayCredentials::FIELDS[$key]) as $name) {
            if (Settings::has("payments.{$key}.{$name}")) {
                $settings["payments.{$key}.{$name}"] = ['clear' => true];
            }
        }
        if (isset(GatewayCredentials::SANDBOX[$key]) && Settings::has("payments.{$key}.sandbox")) {
            $settings["payments.{$key}.sandbox"] = ['clear' => true];
        }
        Settings::set($settings, $request->user());
        AdminAudit::record('payment_gateway.removed', null, null, ['gateway' => $key, 'was_on' => $wasOn]);

        return response()->json(['data' => $this->row($this->gateways->get($key))]);
    }

    /**
     * Customers paying with it keep it on the page whatever was saved (a checkout may complete after a Remove);
     * otherwise added on purpose, or (never added nor removed) already set up: a key set, or switched on by someone
     * (a default doesn't count: Paddle's switch is on by default, which would put it on every fresh page).
     */
    private function added(string $key, int $live): bool
    {
        if ($live > 0) {
            return true;
        }
        if (Settings::has("payments.{$key}.added")) {
            return (bool) Settings::get("payments.{$key}.added");
        }

        return (Settings::has("payments.{$key}.enabled") && (bool) Settings::get("payments.{$key}.enabled"))
            || collect(app(GatewayCredentials::class)->forAdmin($key))->contains('set', true);
    }

    /** A checkout or payment started with the gateway in the last day (the stale-checkout cutoff) that may still complete. */
    private function paymentInFlight(string $key): bool
    {
        $since = now()->subDay();
        if ($key === 'paddle') {
            // Paddle's checkout runs in its overlay; only our "checkout started" record shows one is under way.
            return AuditLog::where('action', 'subscription.checkout_started')->where('created_at', '>', $since)->get(['properties'])
                ->contains(fn (AuditLog $log) => ($log->properties['gateway'] ?? 'paddle') === 'paddle');
        }

        return GatewaySubscription::where('gateway', $key)->where('status', 'pending')->where('created_at', '>', $since)->exists()
            || GatewayPaymentAttempt::where('gateway', $key)->where('status', 'started')->where('created_at', '>', $since)->exists();
    }

    private function liveSubscriptions(string $key): int
    {
        return $key === 'paddle'
            ? Subscription::whereIn('status', SubscriptionMapper::LIVE)->count()
            : GatewaySubscription::where('gateway', $key)->whereIn('status', GatewaySubscription::LIVE)->count();
    }

    private function fillIn(PaymentGateway $gateway): string
    {
        return 'Fill in: '.implode(', ', GatewayCredentials::labels($gateway->key(), $gateway->missingKeys())).'.';
    }

    private function row(PaymentGateway $gateway): array
    {
        $key = $gateway->key();
        $live = $this->liveSubscriptions($key);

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
            'added' => $this->added($key, $live),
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
