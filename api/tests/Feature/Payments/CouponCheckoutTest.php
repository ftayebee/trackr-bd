<?php

namespace Tests\Feature\Payments;

use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\GatewayInvoice;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Billing\BillingAccounts;
use App\Services\Payments\LocalBilling;
use App\Support\InvoiceDocument;
use App\Support\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakePaddle;
use Tests\Support\PaddleWebhook;
use Tests\TestCase;

/** A coupon code discounts the first payment of a new subscription; renewals bill the plan's price. */
class CouponCheckoutTest extends TestCase
{
    use PaddleWebhook;

    private const BKASH = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

    private const STRIPE_SECRET = 'whsec_test';

    private User $owner;

    private Workspace $ws;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        config(['payments.gateways.bkash' => ['sandbox' => true, 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p']]);
        Settings::put('payments.bkash.enabled', true);
        Plan::where('code', 'pro')->update(['price_bdt_month' => 250000]);
        [$this->owner, $this->ws] = $this->userWithWorkspace();
        $this->ws->forceFill(['billing_phone' => '01712345678'])->save();
        $this->makeContainer($this->ws);
        $this->actingAs($this->owner);
    }

    private function coupon(array $attrs = []): Coupon
    {
        return Coupon::create($attrs + ['code' => 'NEWYEAR27', 'type' => 'percent', 'value' => 20, 'new_customers_only' => true, 'active' => true]);
    }

    /** bKash confirms a payment of this many taka. */
    private function fakeBkash(string $paid): void
    {
        Http::fake([
            self::BKASH.'/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'tok']),
            self::BKASH.'/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'TR1', 'bkashURL' => 'https://bkash.test/pay']),
            self::BKASH.'/execute' => Http::response(['statusCode' => '0000', 'transactionStatus' => 'Completed', 'trxID' => 'T1', 'amount' => $paid, 'currency' => 'BDT']),
        ]);
    }

    private function checkout(array $body = []): TestResponse
    {
        return $this->postJson("/api/v1/workspaces/{$this->ws->id}/plan/checkout", $body + ['plan' => 'pro', 'interval' => 'month', 'gateway' => 'bkash', 'coupon' => 'NEWYEAR27']);
    }

    private function payTheOpenInvoice(): void
    {
        $tran = GatewayInvoice::where('status', 'open')->sole()->attempts()->sole()->tran_id;
        $this->get("/payments/return/{$tran}?paymentID=TR1&status=success")->assertRedirectContains('payment=paid');
    }

    public function test_the_first_taka_invoice_is_discounted_and_the_renewal_bills_the_plan_price(): void
    {
        $coupon = $this->coupon();
        $this->fakeBkash('2000.00');

        $this->checkout(['coupon' => ' newyear27 '])->assertOk();

        $first = GatewayInvoice::sole();
        $this->assertSame([200000, 50000, 'NEWYEAR27'], [$first->amount_minor, $first->discount_minor, $first->coupon_code]);
        $this->assertNull(CouponRedemption::sole()->redeemed_at, 'not redeemed until the payment arrives');

        $this->payTheOpenInvoice();

        $sub = GatewaySubscription::sole();
        $this->assertSame(['active', 250000], [$sub->status, $sub->amount_minor]);
        $this->assertSame('pro', $this->ws->fresh()->plan->code);
        $redemption = CouponRedemption::sole();
        $this->assertNotNull($redemption->redeemed_at);
        $this->assertSame([$coupon->id, $this->ws->id, 250000, 50000, $first->id], [$redemption->coupon_id, $redemption->workspace_id, $redemption->full_minor, $redemption->discount_minor, $redemption->gateway_invoice_id]);

        $renewal = app(LocalBilling::class)->issueRenewal($sub);
        $this->assertSame([250000, 0, null], [$renewal->amount_minor, $renewal->discount_minor, $renewal->coupon_code]);
    }

    public function test_the_invoice_document_shows_the_plan_price_the_coupon_and_what_is_due(): void
    {
        $this->coupon();
        $this->fakeBkash('2000.00');
        $this->checkout()->assertOk();

        $html = InvoiceDocument::html(GatewayInvoice::sole());

        $this->assertStringContainsString('BDT 2,500.00', $html);
        $this->assertStringContainsString('Coupon NEWYEAR27', $html);
        $this->assertStringContainsString('BDT 500.00', $html);
        $this->assertStringContainsString('BDT 2,000.00', $html);
    }

    public function test_a_fixed_taka_coupon_takes_its_amount_off(): void
    {
        $this->coupon(['type' => 'fixed', 'value' => 30000, 'currency' => 'BDT']);
        $this->fakeBkash('2200.00');

        $this->checkout()->assertOk();

        $this->assertSame([220000, 30000], [GatewayInvoice::sole()->amount_minor, GatewayInvoice::sole()->discount_minor]);
    }

    public function test_codes_that_cannot_be_used_are_refused_before_anything_is_billed(): void
    {
        $this->coupon(['code' => 'OFF', 'active' => false]);
        $this->coupon(['code' => 'LATER', 'starts_at' => now()->addDay()]);
        $this->coupon(['code' => 'OLD', 'expires_at' => now()->subMinute()]);
        $this->coupon(['code' => 'TOOBIG', 'type' => 'fixed', 'value' => 250000, 'currency' => 'BDT']);
        $this->coupon(['code' => 'DOLLARS', 'type' => 'fixed', 'value' => 500, 'currency' => 'USD']);
        $full = $this->coupon(['code' => 'FULL', 'max_redemptions' => 1]);
        [, $other] = $this->userWithWorkspace('Grace Hopper');
        CouponRedemption::create(['coupon_id' => $full->id, 'workspace_id' => $other->id, 'gateway' => 'bkash', 'currency' => 'BDT', 'full_minor' => 250000, 'discount_minor' => 50000, 'redeemed_at' => now()]);

        $messages = [
            'NOSUCH' => 'This coupon code is not valid.',
            'OFF' => 'This coupon code is not valid.',
            'LATER' => 'This coupon code is not valid.',
            'OLD' => 'This coupon code has expired.',
            'FULL' => 'This coupon code has been used up.',
            'TOOBIG' => 'This coupon code cannot be used with this plan and billing period.',
            'DOLLARS' => 'This coupon code works with card payments in USD only.',
        ];
        foreach ($messages as $code => $message) {
            $this->checkout(['coupon' => $code])->assertStatus(422)->assertJsonPath('errors.coupon.0', $message);
        }
        $this->assertSame(0, GatewaySubscription::count());
        Http::assertNothingSent();
    }

    public function test_an_account_uses_a_code_once_and_a_first_payment_code_only_before_it_has_paid(): void
    {
        $this->coupon(['new_customers_only' => false]);
        $this->coupon(['code' => 'WELCOME']);
        $this->fakeBkash('2000.00');
        $this->checkout()->assertOk();
        $this->payTheOpenInvoice();
        app(LocalBilling::class)->end(GatewaySubscription::sole(), 'canceled', 'left');

        $this->checkout()->assertStatus(422)->assertJsonPath('errors.coupon.0', 'Your account has already used this coupon code.');
        $this->checkout(['coupon' => 'WELCOME'])->assertStatus(422)
            ->assertJsonPath('errors.coupon.0', 'This coupon code is for a first payment only, and your account has paid before.');
    }

    public function test_a_checkout_left_unpaid_does_not_use_the_code_up(): void
    {
        $this->coupon(['max_redemptions' => 1]);
        $this->fakeBkash('2000.00');

        $this->checkout()->assertOk();
        $this->checkout()->assertOk();

        $this->assertSame(1, CouponRedemption::count());
        $this->assertSame(200000, GatewayInvoice::where('status', 'open')->sole()->amount_minor);
    }

    public function test_the_plan_picker_can_check_a_code_first(): void
    {
        $this->coupon();
        $url = "/api/v1/workspaces/{$this->ws->id}/plan/coupon";

        $this->postJson($url, ['code' => 'newyear27'])->assertOk()
            ->assertExactJson(['code' => 'NEWYEAR27', 'type' => 'percent', 'value' => 20, 'currency' => null]);
        $this->postJson($url, ['code' => 'NOSUCH'])->assertStatus(422)->assertJsonValidationErrors('coupon');

        [$stranger] = $this->userWithWorkspace('Grace Hopper');
        $this->actingAs($stranger)->postJson($url, ['code' => 'NEWYEAR27'])->assertForbidden();
    }

    public function test_stripe_takes_the_discount_off_the_first_invoice_only(): void
    {
        config(['payments.gateways.stripe' => ['secret_key' => 'sk_test_123', 'webhook_secret' => self::STRIPE_SECRET]]);
        Settings::put('payments.stripe.enabled', true);
        $this->coupon(['value' => 25]);
        $price = (int) Plan::where('code', 'pro')->first()->activePrice('month')->amount_cents;
        $off = (int) round($price * 0.25);
        Http::fake([
            'https://api.stripe.com/v1/products' => Http::response(['id' => 'prod_pro']),
            'https://api.stripe.com/v1/coupons' => Http::response(['id' => 'co_1']),
            'https://api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/cs_1']),
            'https://api.stripe.com/v1/subscriptions/sub_1' => fn () => Http::response([
                'id' => 'sub_1', 'status' => 'active', 'customer' => 'cus_1', 'current_period_start' => now()->timestamp,
                'current_period_end' => now()->addMonth()->timestamp, 'items' => ['data' => [['id' => 'si_1']]],
                'metadata' => ['gateway_subscription_id' => (string) GatewaySubscription::value('id')],
            ]),
        ]);

        $this->checkout(['gateway' => 'stripe'])->assertOk()->assertJsonPath('redirect_url', 'https://checkout.stripe.com/c/cs_1');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/coupons')
            && [$r['amount_off'], $r['currency'], $r['duration'], $r['max_redemptions']] == [$off, 'usd', 'once', 1]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/checkout/sessions')
            && $r['discounts'][0]['coupon'] === 'co_1' && (int) $r['line_items'][0]['price_data']['unit_amount'] === $price);
        $sub = GatewaySubscription::sole();
        $this->assertSame($price, $sub->amount_minor);

        $this->stripeWebhook(['id' => 'evt_1', 'type' => 'invoice.paid', 'data' => ['object' => [
            'id' => 'in_1', 'subscription' => 'sub_1', 'amount_paid' => $price - $off, 'currency' => 'usd',
            'lines' => ['data' => [['period' => ['start' => now()->timestamp, 'end' => now()->addMonth()->timestamp]]]],
        ]]])->assertOk();

        $invoice = GatewayInvoice::sole();
        $this->assertSame([$price - $off, $off, 'NEWYEAR27'], [$invoice->amount_minor, $invoice->discount_minor, $invoice->coupon_code]);
        $this->assertSame($price, $sub->refresh()->amount_minor);
        $this->assertSame($invoice->id, CouponRedemption::whereNotNull('redeemed_at')->sole()->gateway_invoice_id);
    }

    public function test_paddle_gets_a_discount_for_the_first_bill_and_the_code_is_redeemed_when_the_subscription_starts(): void
    {
        $paddle = FakePaddle::install();
        $paddle->on('POST /discounts', fn (Request $r) => ['data' => ['id' => 'dsc_1'] + $r->data()]);
        $account = app(BillingAccounts::class)->forWorkspace($this->ws);
        $account->customer()->create(['paddle_id' => 'ctm_1', 'name' => 'Acme', 'email' => $account->email]);
        PlanPrice::where('plan_id', Plan::where('code', 'pro')->value('id'))->where('interval', 'month')->update(['paddle_price_id' => 'pri_pro_m']);
        $this->coupon(['value' => 25]);

        $this->checkout(['gateway' => 'paddle'])->assertOk()->assertJsonPath('discount_id', 'dsc_1')->assertJsonPath('price_id', 'pri_pro_m');

        $sent = $paddle->sent('POST /discounts')[0];
        $this->assertSame(['percentage', '25', false, 1, ['pri_pro_m']], [$sent['type'], $sent['amount'], $sent['recur'], $sent['usage_limit'], $sent['restrict_to']]);
        $this->assertNull(CouponRedemption::sole()->redeemed_at);

        $this->paddleWebhook('subscription.created', $this->paddleSubscription('sub_1', 'active', 'ctm_1', 'pri_pro_m', [
            'workspace_id' => $this->ws->id, 'plan_id' => Plan::where('code', 'pro')->value('id'), 'subscription_type' => $this->ws->subscriptionType(),
        ], ['discount' => ['id' => 'dsc_1', 'starts_at' => now()->toIso8601ZuluString(), 'ends_at' => now()->addMonth()->toIso8601ZuluString()]]))->assertOk();

        $this->assertNotNull(CouponRedemption::sole()->redeemed_at);
    }

    public function test_checkout_without_a_code_is_unchanged(): void
    {
        $this->fakeBkash('2500.00');

        $this->checkout(['coupon' => null])->assertOk();

        $this->assertSame([250000, 0, null], [GatewayInvoice::sole()->amount_minor, GatewayInvoice::sole()->discount_minor, GatewayInvoice::sole()->coupon_code]);
        $this->assertSame(0, CouponRedemption::count());
    }

    private function stripeWebhook(array $event): TestResponse
    {
        $payload = json_encode($event);
        $time = time();
        $signature = 't='.$time.',v1='.hash_hmac('sha256', "{$time}.{$payload}", self::STRIPE_SECRET);

        return $this->call('POST', '/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload);
    }
}
