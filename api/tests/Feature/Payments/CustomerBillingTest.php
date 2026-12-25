<?php

namespace Tests\Feature\Payments;

use App\Enums\WorkspaceRole;
use App\Models\Container;
use App\Models\GatewayInvoice;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Support\BdtPrice;
use App\Support\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CustomerBillingTest extends TestCase
{
    private const BKASH = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

    private User $owner;

    private Workspace $ws;

    private Container $container;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        config([
            'payments.gateways.bkash' => ['sandbox' => true, 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p'],
            'payments.gateways.sslcommerz' => ['sandbox' => true, 'store_id' => 'st', 'store_password' => 'pw'],
        ]);
        Settings::put('payments.bkash.enabled', true);
        Settings::put('payments.sslcommerz.enabled', true);
        // Fixture taka prices (poisha); longer periods are worked out from the monthly price.
        Plan::where('code', 'pro')->update(['price_bdt_month' => 250000, 'price_bdt_year' => null]);
        Plan::where('code', 'business')->update(['price_bdt_month' => 500000, 'price_bdt_year' => null]);
        [$this->owner, $this->ws] = $this->userWithWorkspace();
        $this->container = $this->makeContainer($this->ws);
        Http::fake([
            self::BKASH.'/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'tok']),
            self::BKASH.'/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'TR1', 'bkashURL' => 'https://bkash.test/pay']),
            'https://sandbox.sslcommerz.com/gwprocess/v4/api.php' => Http::response(['status' => 'SUCCESS', 'sessionkey' => 'S', 'GatewayPageURL' => 'https://ssl.test/pay']),
        ]);
    }

    /** The account's plan endpoints (one plan covers every container in the workspace). */
    private function url(string $path = ''): string
    {
        $path = ['billing' => '', 'checkout' => '/checkout', 'change-plan' => '/change', 'cancel' => '/cancel',
            'resume-subscription' => '/resume', 'payment-method-url' => '/payment-method-url'][ltrim($path, '/')] ?? $path;

        return "/api/v1/workspaces/{$this->container->workspace_id}/plan{$path}";
    }

    private function activeTaka(): GatewaySubscription
    {
        $pro = Plan::where('code', 'pro')->first();
        $this->container->forceFill(['plan_id' => $pro->id])->save();

        return GatewaySubscription::create([
            'container_id' => $this->container->id, 'workspace_id' => $this->ws->id, 'plan_id' => $pro->id, 'interval' => 'month',
            'gateway' => 'bkash', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'active',
            'current_period_start' => now()->subDays(10), 'current_period_end' => now()->addDays(20),
        ]);
    }

    public function test_state_lists_only_enabled_gateways(): void
    {
        Settings::put('payments.sslcommerz.enabled', false);

        $res = $this->actingAs($this->owner)->getJson($this->url('billing'))->assertOk();

        $this->assertSame(['paddle', 'bkash'], array_column($res->json('gateways'), 'key'));
        $this->assertSame('BDT', $res->json('gateways.1.currency'));
        $this->assertSame('invoice', $res->json('gateways.1.renews'));
        $pro = collect($res->json('available'))->firstWhere('code', 'pro');
        $this->assertSame(['month' => 250000, 'quarter' => 712500, 'half' => 1350000, 'year' => 2490000], $pro['bdt']);
        $this->assertNull($res->json('local'));
    }

    public function test_plan_options_carry_a_whole_taka_estimate_for_the_picker(): void
    {
        Settings::put('billing.bdt_per_usd', 122);

        $res = $this->actingAs($this->owner)->getJson($this->url('billing'))->assertOk();

        $pro = collect($res->json('available'))->firstWhere('code', 'pro');
        // The admin's taka price wins where set (৳2,500 a month); otherwise dollars at the display rate, rounded to ৳10.
        $this->assertSame(2500, $pro['bdt_estimate']['month']);
        $this->assertSame(BdtPrice::for(Plan::where('code', 'pro')->first(), 'year'), $pro['bdt_estimate']['year']);
        $this->assertNotNull($pro['bdt_estimate']['year']);
    }

    public function test_checkout_with_bkash_returns_redirect_and_saves_phone(): void
    {
        $this->actingAs($this->owner)->postJson($this->url('checkout'), ['plan' => 'pro', 'interval' => 'month', 'gateway' => 'bkash'])
            ->assertStatus(422)->assertJsonValidationErrors('phone');

        $this->postJson($this->url('checkout'), ['plan' => 'pro', 'interval' => 'month', 'gateway' => 'bkash', 'phone' => '01712345678'])
            ->assertOk()->assertJsonPath('redirect_url', 'https://bkash.test/pay');

        $this->assertSame('01712345678', $this->ws->refresh()->billing_phone);
        $this->assertSame('pending', GatewaySubscription::sole()->status);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/create') && $r['payerReference'] === '01712345678');
    }

    public function test_paying_with_a_disabled_gateway_is_refused(): void
    {
        $sub = $this->activeTaka();
        $invoice = GatewayInvoice::create([
            'gateway_subscription_id' => $sub->id, 'workspace_id' => $this->ws->id, 'container_id' => $this->container->id,
            'plan_id' => $sub->plan_id, 'interval' => 'month', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'open',
            'period_start' => $sub->current_period_end, 'period_end' => $sub->current_period_end->copy()->addMonth(), 'due_at' => $sub->current_period_end,
        ]);
        $this->ws->forceFill(['billing_phone' => '01712345678'])->save();
        Settings::put('payments.bkash.enabled', false);
        $this->actingAs($this->owner);

        $this->postJson("/api/v1/gateway-invoices/{$invoice->id}/pay", ['gateway' => 'bkash'])->assertStatus(422)->assertJsonValidationErrors('gateway');
        $this->postJson("/api/v1/gateway-invoices/{$invoice->id}/pay", ['gateway' => 'paddle'])->assertStatus(422);
        $this->postJson("/api/v1/gateway-invoices/{$invoice->id}/pay", ['gateway' => 'sslcommerz'])
            ->assertOk()->assertJsonPath('redirect_url', 'https://ssl.test/pay');
    }

    public function test_cannot_checkout_twice(): void
    {
        $this->activeTaka();

        $this->actingAs($this->owner)->postJson($this->url('checkout'), ['plan' => 'business', 'interval' => 'month', 'gateway' => 'bkash', 'phone' => '01712345678'])
            ->assertStatus(409)->assertJsonPath('error', 'already_subscribed');
    }

    public function test_taka_change_is_scheduled_for_renewal(): void
    {
        $sub = $this->activeTaka();

        $res = $this->actingAs($this->owner)->postJson($this->url('change-plan'), ['plan' => 'business', 'interval' => 'month'])->assertOk();

        $this->assertSame(Plan::where('code', 'business')->value('id'), $sub->refresh()->scheduled_plan_id);
        $this->assertSame('pro', $this->container->refresh()->plan->code);
        $res->assertJsonPath('local.scheduled.plan.code', 'business')->assertJsonPath('local.gateway', 'bkash');

        $this->postJson($this->url('cancel'))->assertOk()->assertJsonPath('local.cancel_at_period_end', true);
        $this->postJson($this->url('resume-subscription'))->assertOk()->assertJsonPath('local.cancel_at_period_end', false);
        $this->getJson($this->url('payment-method-url'))->assertStatus(409);
    }

    public function test_invoice_list_and_pay_requires_billing_role(): void
    {
        $sub = $this->activeTaka();
        $invoice = GatewayInvoice::create([
            'gateway_subscription_id' => $sub->id, 'workspace_id' => $this->ws->id, 'container_id' => $this->container->id,
            'plan_id' => $sub->plan_id, 'interval' => 'month', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'open',
            'period_start' => now(), 'period_end' => now()->addMonth(), 'due_at' => now(),
        ]);
        $dev = User::factory()->create();
        $this->ws->addMember($dev, WorkspaceRole::Developer);

        $this->actingAs($this->owner)->getJson("/api/v1/workspaces/{$this->ws->id}/gateway-invoices")->assertOk()
            ->assertJsonPath('data.0.number', $invoice->number)
            ->assertJsonPath('data.0.container.name', 'Main site')
            ->assertJsonPath('data.0.plan.code', 'pro')
            ->assertJsonMissingPath('data.0.pay_token')
            ->assertJsonPath('gateways.1.key', 'bkash')
            ->assertJsonPath('billing_phone', null);
        $this->actingAs($dev)->getJson("/api/v1/workspaces/{$this->ws->id}/gateway-invoices")->assertForbidden();
        $this->actingAs($dev)->postJson("/api/v1/gateway-invoices/{$invoice->id}/pay", ['gateway' => 'bkash'])->assertForbidden();
    }

    public function test_deleting_a_container_leaves_the_account_billing_alone(): void
    {
        $sub = $this->activeTaka();
        GatewayInvoice::create([
            'gateway_subscription_id' => $sub->id, 'workspace_id' => $this->ws->id, 'container_id' => $this->container->id,
            'plan_id' => $sub->plan_id, 'interval' => 'month', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'open',
            'period_start' => now(), 'period_end' => now()->addMonth(), 'due_at' => now(),
        ]);

        $this->actingAs($this->owner)->deleteJson("/api/v1/containers/{$this->container->id}")->assertSuccessful();

        // The plan is the account's: deleting a container leaves billing alone.
        $this->assertSame('active', $sub->refresh()->status);
        $this->assertSame('open', GatewayInvoice::sole()->status);
    }
}
