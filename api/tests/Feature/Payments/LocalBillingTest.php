<?php

namespace Tests\Feature\Payments;

use App\Models\Container;
use App\Models\GatewayInvoice;
use App\Models\GatewayPaymentAttempt;
use App\Models\GatewaySubscription;
use App\Models\NotificationChannel;
use App\Models\NotificationDelivery;
use App\Models\Plan;
use App\Notifications\PaymentReceived;
use App\Services\Billing\BillingAccounts;
use App\Services\Payments\LocalBilling;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Support\MakesGatewayInvoices;
use Tests\TestCase;

class LocalBillingTest extends TestCase
{
    use MakesGatewayInvoices;

    private const BASE = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

    private Container $container;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        config(['payments.gateways.bkash' => ['sandbox' => true, 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p']]);
        Settings::put('payments.bkash.enabled', true);
        Plan::where('code', 'pro')->update(['price_bdt_month' => 250000, 'price_bdt_year' => 2500000]);
        [, $ws] = $this->userWithWorkspace();
        $this->container = $this->makeContainer($ws);
    }

    private function fakeBkash(string $amount = '2500.00'): void
    {
        Http::fake([
            self::BASE.'/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'tok']),
            self::BASE.'/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'TR001', 'bkashURL' => 'https://bkash.test/pay']),
            self::BASE.'/execute' => Http::sequence()
                ->push(['statusCode' => '0000', 'trxID' => 'TRX9', 'transactionStatus' => 'Completed', 'amount' => $amount, 'currency' => 'BDT'])
                ->push(['statusCode' => '2062', 'statusMessage' => 'already completed']),
            self::BASE.'/payment/status' => Http::response(['statusCode' => '0000', 'trxID' => 'TRX9', 'transactionStatus' => 'Completed', 'amount' => $amount, 'currency' => 'BDT']),
        ]);
    }

    private function checkout(): GatewayPaymentAttempt
    {
        $url = app(LocalBilling::class)->checkoutTaka($this->container->workspace, Plan::where('code', 'pro')->first(), 'month', 'bkash', $this->payer());
        $this->assertSame('https://bkash.test/pay', $url);

        return GatewayPaymentAttempt::latest('id')->first();
    }

    public function test_taka_checkout_then_return_activates_plan(): void
    {
        $this->fakeBkash();
        $attempt = $this->checkout();

        $this->get("/payments/return/{$attempt->tran_id}?paymentID=TR001&status=success")
            ->assertRedirect(config('platform.frontend_url').'/app/billing?payment=paid');

        $this->assertSame('pro', $this->container->refresh()->plan->code);
        $sub = GatewaySubscription::sole();
        $this->assertSame('active', $sub->status);
        $this->assertSame(250000, $sub->amount_minor);
        $this->assertTrue($sub->current_period_end->between(now()->addMonth()->subMinute(), now()->addMonth()->addMinute()));
        $invoice = GatewayInvoice::sole();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('bkash', $invoice->paid_gateway);
        $this->assertSame('TRX9', $invoice->reference);
        Notification::assertSentTimes(PaymentReceived::class, 1);
    }

    public function test_amount_mismatch_is_not_paid(): void
    {
        $this->fakeBkash('100.00');
        $attempt = $this->checkout();

        $this->get("/payments/return/{$attempt->tran_id}?paymentID=TR001&status=success")->assertRedirectContains('payment=failed');

        $this->assertSame('failed', $attempt->refresh()->status);
        $this->assertSame('amount_mismatch', $attempt->failure_reason);
        $this->assertSame('open', GatewayInvoice::sole()->status);
        $this->assertSame('free', $this->container->refresh()->plan->code);
    }

    public function test_verifying_the_same_attempt_twice_extends_once(): void
    {
        $this->fakeBkash();
        $attempt = $this->checkout();

        $this->get("/payments/return/{$attempt->tran_id}?paymentID=TR001&status=success");
        $end = GatewaySubscription::sole()->current_period_end;
        $this->get("/payments/return/{$attempt->tran_id}?paymentID=TR001&status=success")->assertRedirectContains('payment=paid');

        $this->assertEquals($end, GatewaySubscription::sole()->current_period_end);
        Notification::assertSentTimes(PaymentReceived::class, 1);
        Http::assertSentCount(3); // grant, create, one execute
    }

    public function test_canceled_return_leaves_subscription_pending(): void
    {
        $this->fakeBkash();
        $attempt = $this->checkout();

        $this->get("/payments/return/{$attempt->tran_id}?paymentID=TR001&status=cancel")->assertRedirectContains('payment=canceled');

        $this->assertSame('canceled', $attempt->refresh()->status);
        $this->assertSame('pending', GatewaySubscription::sole()->status);
        $this->assertSame('open', GatewayInvoice::sole()->status);
    }

    public function test_unknown_attempt_is_404(): void
    {
        $this->get('/payments/return/NOPE')->assertNotFound();
    }

    public function test_new_checkout_voids_the_previous_pending_one(): void
    {
        $this->fakeBkash();
        $this->checkout();
        $this->checkout();

        $this->assertSame(['canceled', 'pending'], GatewaySubscription::orderBy('id')->pluck('status')->all());
        $this->assertSame(['void', 'open'], GatewayInvoice::orderBy('id')->pluck('status')->all());
    }

    public function test_payment_for_an_ended_subscription_is_flagged_not_applied(): void
    {
        $this->fakeBkash();
        $channel = NotificationChannel::create(['type' => 'email', 'name' => 'Ops', 'config' => ['to' => 'ops@example.test'], 'enabled' => true]);
        DB::table('notification_routes')->insert(['channel_id' => $channel->id, 'event' => 'payment.orphaned']);
        $attempt = $this->checkout();
        GatewaySubscription::sole()->update(['status' => 'ended']);

        $this->get("/payments/return/{$attempt->tran_id}?paymentID=TR001&status=success");

        $this->assertSame('paid_late', GatewayInvoice::sole()->status);
        $this->assertSame('paid', $attempt->refresh()->status);
        $this->assertSame('free', $this->container->refresh()->plan->code);
        $this->assertSame(1, NotificationDelivery::where('event', 'payment.orphaned')->count());
    }

    public function test_plan_without_bdt_price_cannot_checkout_in_taka(): void
    {
        Plan::where('code', 'pro')->update(['price_bdt_month' => null]);

        $this->expectException(ValidationException::class);
        app(LocalBilling::class)->checkoutTaka($this->container->workspace, Plan::where('code', 'pro')->first(), 'month', 'bkash', $this->payer());
    }

    public function test_disabled_gateway_cannot_checkout(): void
    {
        Settings::put('payments.bkash.enabled', false);

        $this->expectException(ValidationException::class);
        app(LocalBilling::class)->checkoutTaka($this->container->workspace, Plan::where('code', 'pro')->first(), 'month', 'bkash', $this->payer());
    }

    private function routeOrphaned(): void
    {
        $this->routeEvent('payment.orphaned');
    }

    private function routeEvent(string $event): void
    {
        $channel = NotificationChannel::create(['type' => 'email', 'name' => 'Ops', 'config' => ['to' => 'ops@example.test'], 'enabled' => true]);
        DB::table('notification_routes')->insert(['channel_id' => $channel->id, 'event' => $event]);
    }

    public function test_the_first_payment_tells_the_admins_a_subscription_started_and_a_renewal_does_not(): void
    {
        $this->routeEvent('subscription.created');
        $this->fakeBkash();
        $attempt = $this->checkout();

        $this->get("/payments/return/{$attempt->tran_id}?paymentID=TR001&status=success")->assertRedirectContains('payment=paid');

        $delivery = NotificationDelivery::where('event', 'subscription.created')->sole();
        $this->assertStringContainsString($this->container->workspace->name.': Pro, ', $delivery->payload['summary']);
        $this->assertStringContainsString('for month (bkash)', $delivery->payload['summary']);
        $this->assertSame('bkash', $delivery->payload['gateway']);

        // A renewal paid on the now-active subscription is not a new subscription.
        app(LocalBilling::class)->applyPaidInvoice(GatewayInvoice::sole());
        $this->assertSame(1, NotificationDelivery::where('event', 'subscription.created')->count());
    }

    public function test_payment_after_the_account_was_deleted_is_flagged_not_applied(): void
    {
        $this->fakeBkash();
        $this->routeOrphaned();
        $attempt = $this->checkout();
        $this->container->workspace->delete();

        $this->get("/payments/return/{$attempt->tran_id}?paymentID=TR001&status=success");

        $this->assertSame('paid_late', GatewayInvoice::sole()->status);
        $this->assertSame(1, NotificationDelivery::where('event', 'payment.orphaned')->count());
    }

    public function test_ipn_then_return_for_one_attempt_pays_once(): void
    {
        config(['payments.gateways.sslcommerz' => ['sandbox' => true, 'store_id' => 'store', 'store_password' => 'pw']]);
        Settings::put('payments.sslcommerz.enabled', true);
        Http::fake([
            'https://sandbox.sslcommerz.com/gwprocess/v4/api.php' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://ssl.test/pay']),
            'https://sandbox.sslcommerz.com/validator/*' => function () {
                $attempt = GatewayPaymentAttempt::latest('id')->first();

                return Http::response(['status' => 'VALID', 'tran_id' => $attempt->tran_id, 'amount' => '2500.00', 'currency_type' => 'BDT', 'bank_tran_id' => 'B1']);
            },
        ]);
        app(LocalBilling::class)->checkoutTaka($this->container->workspace, Plan::where('code', 'pro')->first(), 'month', 'sslcommerz', $this->payer());
        $attempt = GatewayPaymentAttempt::latest('id')->first();

        $this->post('/payments/ipn/sslcommerz', ['tran_id' => $attempt->tran_id, 'val_id' => 'V1', 'status' => 'VALID'])->assertOk();
        $this->post("/payments/return/{$attempt->tran_id}", ['val_id' => 'V1', 'status' => 'VALID']);

        $this->assertSame('paid', GatewayInvoice::sole()->status);
        $this->assertSame('active', GatewaySubscription::sole()->status);
        Notification::assertSentTimes(PaymentReceived::class, 1);
    }

    public function test_taka_payment_on_container_paying_with_paddle_is_flagged(): void
    {
        $this->fakeBkash();
        $this->routeOrphaned();
        $attempt = $this->checkout();
        $account = app(BillingAccounts::class)->forWorkspace($this->container->workspace);
        $account->subscriptions()->create(['type' => $this->container->workspace->subscriptionType(), 'paddle_id' => 'sub_paddle', 'status' => 'active']);

        $this->get("/payments/return/{$attempt->tran_id}?paymentID=TR001&status=success");

        $this->assertSame('paid_late', GatewayInvoice::sole()->status);
        $this->assertNotSame('active', GatewaySubscription::sole()->status);
        $this->assertSame(1, NotificationDelivery::where('event', 'payment.orphaned')->count());
    }

    public function test_a_second_live_subscription_is_refused(): void
    {
        $this->fakeBkash();
        $attempt = $this->checkout();
        $plan = Plan::where('code', 'pro')->first();
        GatewaySubscription::create([
            'container_id' => $this->container->id, 'workspace_id' => $this->container->workspace_id, 'plan_id' => $plan->id,
            'interval' => 'month', 'gateway' => 'eps', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'active',
            'current_period_start' => now(), 'current_period_end' => now()->addMonth(),
        ]);

        $this->get("/payments/return/{$attempt->tran_id}?paymentID=TR001&status=success");

        $this->assertSame(1, GatewaySubscription::whereIn('status', ['active', 'past_due'])->count());
        $this->assertSame('paid_late', GatewayInvoice::sole()->status);
    }
}
