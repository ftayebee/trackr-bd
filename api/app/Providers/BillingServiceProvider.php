<?php

namespace App\Providers;

use App\Http\Controllers\Admin\ContainerAdminController;
use App\Http\Controllers\Admin\CustomerAdminController;
use App\Http\Controllers\Admin\SettingsAdminController;
use App\Http\Resources\Admin\AdminCustomerResource;
use App\Models\Container;
use App\Models\Subscription;
use App\Models\WebhookEvent;
use App\Models\Workspace;
use App\Services\Billing\PaddleClient;
use App\Services\Billing\SubscriptionMapper;
use App\Support\Settings;
use Illuminate\Support\ServiceProvider;
use Laravel\Paddle\Cashier;

/** Plugs billing into the admin hook points left by the customers, containers and settings screens. */
class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Our own /paddle/webhook route (bootstrap/app.php) adds replay and ordering guards.
        Cashier::ignoreRoutes();
        Cashier::useSubscriptionModel(Subscription::class);
    }

    public function boot(): void
    {
        CustomerAdminController::$deleteGuards['billing'] = fn (Workspace $w) => self::liveSubscriptions($w) > 0
            ? 'This customer has live subscriptions. Cancel them first (Admin → Subscriptions).'
            : null;

        ContainerAdminController::$compGuards['billing'] = fn (Container $c) => $c->liveSubscription()
            ? 'This container has a paid subscription. Cancel it before giving a comp.'
            : null;

        AdminCustomerResource::$billing = function (Workspace $w) {
            $w->loadMissing('billingAccount.customer');
            $account = $w->billingAccount;
            if (! $account) {
                return null; // never billed: the owner's email would be used on first checkout
            }

            return [
                'email' => $w->billingEmail(),
                'account_id' => $account->id,
                'name' => $account->name,
                'paddle_customer_id' => $account->customer?->paddle_id,
                'active_subscriptions' => self::liveSubscriptions($w),
            ];
        };

        SettingsAdminController::$sections['paddle'] = fn () => [
            'environment' => config('cashier.sandbox') ? 'sandbox' : 'live',
            'api_key' => PaddleClient::configured(),
            'client_side_token' => (string) config('cashier.client_side_token') !== '',
            'webhook_secret' => (string) config('cashier.webhook_secret') !== '',
            'webhook_url' => rtrim((string) config('app.url'), '/').'/paddle/webhook',
            'last_webhook_at' => WebhookEvent::max('created_at'),
            'last_sync_at' => Settings::get('billing.last_sync_at') ?: null,
        ];
    }

    private static function liveSubscriptions(Workspace $w): int
    {
        $types = $w->containers()->pluck('id')->map(fn ($id) => "container:{$id}");

        return Subscription::whereIn('type', $types)->whereIn('status', SubscriptionMapper::LIVE)->count();
    }
}
