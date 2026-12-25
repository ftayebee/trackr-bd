<?php

namespace Tests\Feature\Payments;

use App\Models\Container;
use App\Models\GatewayInvoice;
use App\Models\GatewaySubscription;
use App\Models\NotificationChannel;
use App\Models\NotificationDelivery;
use App\Models\Plan;
use App\Notifications\PaymentFailed;
use App\Notifications\PaymentReceived;
use App\Services\Billing\BillingAccounts;
use App\Services\Payments\Gateways\StripeGateway;
use App\Services\Payments\LocalBilling;
use App\Support\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StripeTest extends TestCase
{
    private const SECRET = 'whsec_test';

    private Container $container;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        config(['payments.gateways.stripe' => ['secret_key' => 'sk_test_123', 'webhook_secret' => self::SECRET]]);
        Settings::put('payments.stripe.enabled', true);
        [, $ws] = $this->userWithWorkspace();
        $this->container = $this->makeContainer($ws);
        $start = now()->timestamp;
        Http::fake([
            'https://api.stripe.com/v1/products' => Http::response(['id' => 'prod_pro']),
            'https://api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/cs_1']),
            'https://api.stripe.com/v1/subscriptions/sub_1' => fn (Request $r) => $r->method() === 'DELETE'
                ? Http::response(['id' => 'sub_1', 'status' => 'canceled'])
                : Http::response([
                    'id' => 'sub_1', 'status' => 'active', 'customer' => 'cus_1', 'cancel_at_period_end' => false,
                    'current_period_start' => $start, 'current_period_end' => now()->addMonth()->timestamp,
                    'items' => ['data' => [['id' => 'si_1']]],
                    'metadata' => ['gateway_subscription_id' => (string) GatewaySubscription::where('gateway', 'stripe')->latest('id')->value('id')],
                ]),
        ]);
    }

    private function checkout(): GatewaySubscription
    {
        $url = app(LocalBilling::class)->checkoutStripe($this->container->workspace, Plan::where('code', 'pro')->first(), 'month', 'ada@example.test');
        $this->assertSame('https://checkout.stripe.com/c/cs_1', $url);

        return GatewaySubscription::latest('id')->first();
    }

    private function webhook(array $event, ?string $signature = null, ?int $time = null): TestResponse
    {
        $payload = json_encode($event);
        $time ??= time();
        $signature ??= 't='.$time.',v1='.hash_hmac('sha256', "{$time}.{$payload}", self::SECRET);

        return $this->call('POST', '/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload);
    }

    private function completed(GatewaySubscription $sub, string $id = 'evt_1', string $paymentStatus = 'paid'): TestResponse
    {
        return $this->webhook(['id' => $id, 'type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_1', 'mode' => 'subscription', 'subscription' => 'sub_1', 'customer' => 'cus_1', 'payment_status' => $paymentStatus,
            'metadata' => ['gateway_subscription_id' => (string) $sub->id],
        ]]]);
    }

    private function invoicePaid(string $id = 'in_1', string $event = 'evt_2', bool $basil = false): TestResponse
    {
        $object = ['id' => $id, 'amount_paid' => 2900, 'currency' => 'usd',
            'lines' => ['data' => [['period' => ['start' => now()->timestamp, 'end' => now()->addMonth()->timestamp]]]]];
        $object += $basil ? ['parent' => ['subscription_details' => ['subscription' => 'sub_1']]] : ['subscription' => 'sub_1'];

        return $this->webhook(['id' => $event, 'type' => 'invoice.paid', 'data' => ['object' => $object]]);
    }

    private function canceledAtStripe(): bool
    {
        return Http::recorded(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscriptions/sub_1'))->isNotEmpty();
    }

    private function orphanedEvents(): int
    {
        return NotificationDelivery::where('event', 'payment.orphaned')->count();
    }

    private function routeOrphanedEvents(): void
    {
        $channel = NotificationChannel::create(['type' => 'email', 'name' => 'Ops', 'config' => ['to' => 'ops@example.test'], 'enabled' => true]);
        DB::table('notification_routes')->insert(['channel_id' => $channel->id, 'event' => 'payment.orphaned']);
    }

    public function test_checkout_finished_after_local_cancel_is_canceled_at_stripe(): void
    {
        $this->routeOrphanedEvents();
        $sub = $this->checkout();
        $sub->update(['status' => 'canceled', 'ended_at' => now()]);

        $this->completed($sub)->assertOk();
        $this->invoicePaid()->assertOk();

        $this->assertSame('canceled', $sub->refresh()->status);
        $this->assertSame('free', $this->container->refresh()->plan->code);
        $this->assertTrue($this->canceledAtStripe());
        $this->assertSame('paid_late', GatewayInvoice::sole()->status);
        $this->assertGreaterThanOrEqual(1, $this->orphanedEvents());
    }

    public function test_renewal_for_a_deleted_account_is_canceled_at_stripe(): void
    {
        $this->routeOrphanedEvents();
        $sub = $this->checkout();
        $this->completed($sub);
        $this->container->workspace->delete();

        $this->invoicePaid()->assertOk();

        $this->assertTrue($this->canceledAtStripe());
        $this->assertSame('paid_late', GatewayInvoice::sole()->status);
        $this->assertNotSame('active', $sub->refresh()->status);
        $this->assertSame(1, $this->orphanedEvents());
    }

    public function test_checkout_on_container_already_paying_with_paddle_is_refused(): void
    {
        $sub = $this->checkout();
        $account = app(BillingAccounts::class)->forWorkspace($this->container->workspace);
        $account->subscriptions()->create(['type' => $this->container->workspace->subscriptionType(), 'paddle_id' => 'sub_paddle', 'status' => 'active']);

        $this->completed($sub)->assertOk();

        $this->assertNotSame('active', $sub->refresh()->status);
        $this->assertTrue($this->canceledAtStripe());
    }

    public function test_unpaid_session_waits_for_the_invoice(): void
    {
        $sub = $this->checkout();

        $this->completed($sub, paymentStatus: 'unpaid')->assertOk();
        $this->assertSame('pending', $sub->refresh()->status);
        $this->assertSame('free', $this->container->refresh()->plan->code);

        $this->invoicePaid()->assertOk();
        $this->assertSame('active', $sub->refresh()->status);
        $this->assertSame('pro', $this->container->refresh()->plan->code);
    }

    public function test_invoice_paid_before_session_completed_activates(): void
    {
        $sub = $this->checkout();

        $this->invoicePaid()->assertOk();
        $this->completed($sub, 'evt_late')->assertOk();

        $sub->refresh();
        $this->assertSame('active', $sub->status);
        $this->assertSame('sub_1', $sub->external_id);
        $this->assertSame('pro', $this->container->refresh()->plan->code);
        $this->assertSame('paid', GatewayInvoice::sole()->status);
    }

    public function test_newer_api_version_invoice_shape_is_understood(): void
    {
        $sub = $this->checkout();
        $this->completed($sub);

        $this->invoicePaid(basil: true)->assertOk();

        $this->assertSame('paid', GatewayInvoice::sole()->status);
        $this->assertSame('in_1', GatewayInvoice::sole()->reference);
    }

    public function test_checkout_creates_subscription_mode_session(): void
    {
        $sub = $this->checkout();

        $this->assertSame('pending', $sub->status);
        $this->assertSame('USD', $sub->currency);
        $this->assertSame(Plan::where('code', 'pro')->first()->activePrice('month')->amount_cents, $sub->amount_minor);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/checkout/sessions')
            && $r->header('Authorization')[0] === 'Bearer sk_test_123'
            && $r['mode'] === 'subscription' && $r['customer_email'] === 'ada@example.test'
            && $r['line_items'][0]['price_data']['currency'] === 'usd'
            && (int) $r['line_items'][0]['price_data']['unit_amount'] === $sub->amount_minor
            && $r['line_items'][0]['price_data']['recurring']['interval'] === 'month'
            && $r['line_items'][0]['price_data']['product'] === 'prod_pro'
            && $r['subscription_data']['metadata']['gateway_subscription_id'] === (string) $sub->id);
    }

    public function test_rejects_bad_or_stale_signatures(): void
    {
        $event = ['id' => 'evt_x', 'type' => 'invoice.paid', 'data' => ['object' => []]];

        $this->webhook($event, 't='.time().',v1=deadbeef')->assertStatus(400);
        $this->webhook($event, time: time() - 301)->assertStatus(400);
        $this->webhook($event, '')->assertStatus(400);
        config(['payments.gateways.stripe.webhook_secret' => '']);
        $this->webhook($event)->assertStatus(400);
    }

    public function test_session_completed_tells_the_admins_a_subscription_started(): void
    {
        $channel = NotificationChannel::create(['type' => 'email', 'name' => 'Ops', 'config' => ['to' => 'ops@example.test'], 'enabled' => true]);
        DB::table('notification_routes')->insert(['channel_id' => $channel->id, 'event' => 'subscription.created']);
        $sub = $this->checkout();

        $this->completed($sub)->assertOk();
        $this->completed($sub)->assertOk();

        $delivery = NotificationDelivery::where('event', 'subscription.created')->sole();
        $this->assertStringContainsString($this->container->workspace->name.': Pro (stripe)', $delivery->payload['summary']);
    }

    public function test_session_completed_activates_container(): void
    {
        $sub = $this->checkout();

        $this->completed($sub)->assertOk();

        $sub->refresh();
        $this->assertSame('active', $sub->status);
        $this->assertSame('sub_1', $sub->external_id);
        $this->assertSame('cus_1', $sub->external_customer_id);
        $this->assertSame('si_1', $sub->external_item_id);
        $this->assertSame('pro', $this->container->refresh()->plan->code);
    }

    public function test_invoice_paid_extends_and_records_invoice(): void
    {
        $sub = $this->checkout();
        $this->completed($sub);
        $end = now()->addMonths(2)->startOfSecond();

        $this->webhook(['id' => 'evt_2', 'type' => 'invoice.paid', 'data' => ['object' => [
            'id' => 'in_1', 'subscription' => 'sub_1', 'amount_paid' => 2900, 'currency' => 'usd',
            'lines' => ['data' => [['period' => ['start' => now()->addMonth()->timestamp, 'end' => $end->timestamp]]]],
        ]]])->assertOk();

        $invoice = GatewayInvoice::sole();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('stripe', $invoice->paid_gateway);
        $this->assertSame('in_1', $invoice->reference);
        $this->assertSame(2900, $invoice->amount_minor);
        $this->assertSame('USD', $invoice->currency);
        $this->assertTrue($sub->refresh()->current_period_end->eq($end));
        Notification::assertSentTimes(PaymentReceived::class, 1);
    }

    public function test_payment_failed_marks_past_due(): void
    {
        $sub = $this->checkout();
        $this->completed($sub);

        $this->webhook(['id' => 'evt_3', 'type' => 'invoice.payment_failed', 'data' => ['object' => ['id' => 'in_2', 'subscription' => 'sub_1']]])->assertOk();

        $this->assertSame('past_due', $sub->refresh()->status);
        $this->assertSame('past_due', $this->container->workspace->refresh()->billing_state);
        Notification::assertSentTimes(PaymentFailed::class, 1);
    }

    public function test_subscription_deleted_returns_to_free(): void
    {
        $sub = $this->checkout();
        $this->completed($sub);

        $this->webhook(['id' => 'evt_4', 'type' => 'customer.subscription.deleted', 'data' => ['object' => ['id' => 'sub_1', 'status' => 'canceled']]])->assertOk();

        $this->assertSame('canceled', $sub->refresh()->status);
        $this->assertSame('free', $this->container->refresh()->plan->code);
    }

    public function test_subscription_updated_syncs_cancel_at_period_end(): void
    {
        $sub = $this->checkout();
        $this->completed($sub);

        $this->webhook(['id' => 'evt_5', 'type' => 'customer.subscription.updated', 'data' => ['object' => [
            'id' => 'sub_1', 'status' => 'active', 'cancel_at_period_end' => true, 'current_period_end' => now()->addDays(10)->timestamp,
        ]]])->assertOk();

        $this->assertTrue($sub->refresh()->cancel_at_period_end);
    }

    public function test_replayed_event_is_ignored(): void
    {
        $sub = $this->checkout();
        $this->completed($sub);
        $paid = ['id' => 'evt_9', 'type' => 'invoice.paid', 'data' => ['object' => [
            'id' => 'in_9', 'subscription' => 'sub_1', 'amount_paid' => 2900, 'currency' => 'usd',
            'lines' => ['data' => [['period' => ['start' => now()->timestamp, 'end' => now()->addMonth()->timestamp]]]],
        ]]];

        $this->webhook($paid)->assertOk();
        $this->webhook($paid)->assertOk();

        $this->assertSame(1, GatewayInvoice::count());
        Notification::assertSentTimes(PaymentReceived::class, 1);
    }

    public function test_signature_helper(): void
    {
        $t = time();
        $this->assertTrue(StripeGateway::verifySignature('{}', "t={$t},v1=".hash_hmac('sha256', "{$t}.{}", 's'), 's'));
        $this->assertFalse(StripeGateway::verifySignature('{}', "t={$t},v1=".hash_hmac('sha256', "{$t}.{}", 'other'), 's'));
        $this->assertFalse(StripeGateway::verifySignature('{}', null, 's'));
    }
}
