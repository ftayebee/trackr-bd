<?php

namespace App\Providers;

use App\Http\Controllers\Admin\CustomerAdminController;
use App\Http\Controllers\Admin\SettingsAdminController;
use App\Http\Resources\Admin\AdminCustomerResource;
use App\Models\Container;
use App\Models\GatewaySubscription;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\WebhookEvent;
use App\Models\Workspace;
use App\Services\Billing\PaddleClient;
use App\Services\Billing\SubscriptionMapper;
use App\Services\Billing\SubscriptionPresenter;
use App\Services\DomainLimits;
use App\Services\PlanLimitsChanged;
use App\Services\Usage\LimitEvaluator;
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
        Cashier::useTransactionModel(Transaction::class);
    }

    public function boot(): void
    {
        // A plan change (subscription, plan limit edit) re-checks usage limits at once: an upgrade unblocks.
        $reevaluate = fn (Workspace $w) => app(LimitEvaluator::class)->evaluate($w->fresh());
        SubscriptionMapper::$planChanged['limits'] = $reevaluate;
        PlanLimitsChanged::$hooks['limits'] = $reevaluate;
        $domainCheck = fn (Workspace $w) => $w->containers()->each(fn (Container $c) => app(DomainLimits::class)->check($c));
        SubscriptionMapper::$planChanged['domains'] = $domainCheck;
        PlanLimitsChanged::$hooks['domains'] = $domainCheck;

        CustomerAdminController::$deleteGuards['billing'] = fn (Workspace $w) => self::liveSubscriptions($w) > 0
            || GatewaySubscription::where('workspace_id', $w->id)->whereIn('status', GatewaySubscription::LIVE)->exists()
            ? 'This customer has live subscriptions. Cancel them first (Admin → Subscriptions).'
            : null;

        CustomerAdminController::$compGuards['billing'] = fn (Workspace $w) => $w->isPaying()
            ? 'This customer has a paid subscription. Cancel it before giving a complimentary plan.'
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

        AdminCustomerResource::$summary = function (Workspace $w) {
            $subs = self::subscriptionsOf($w)->whereIn('status', ['active', 'trialing', 'past_due']);

            return ['mrr_cents' => $subs->sum(fn (Subscription $s) => $s->mrrCents()), 'paid_containers' => $subs->count()];
        };
        AdminCustomerResource::$subscriptions = fn (Workspace $w) => SubscriptionPresenter::rows(self::subscriptionsOf($w));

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
        return self::subscriptionsOf($w)->whereIn('status', SubscriptionMapper::LIVE)->count();
    }

    /** Every Paddle subscription of the account, newest first. */
    private static function subscriptionsOf(Workspace $w)
    {
        return Subscription::with('items')->where('type', $w->subscriptionType())->latest('id')->get();
    }
}
