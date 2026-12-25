<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\GatewayInvoice;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentGatewaysAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->platformAdmin());
        config(['payments.gateways.sslcommerz' => ['sandbox' => true, 'store_id' => 'store-id-value', 'store_password' => 'super-secret-store-pass']]);
        config(['payments.gateways.bkash' => ['sandbox' => true, 'app_key' => '', 'app_secret' => '', 'username' => '', 'password' => '']]);
    }

    public function test_lists_gateways_with_missing_keys_and_no_secrets(): void
    {
        $res = $this->getJson('/api/v1/admin/payment-gateways')->assertOk();

        $this->assertSame(['paddle', 'stripe', 'bkash', 'sslcommerz', 'eps'], array_column($res->json('data'), 'key'));
        $bkash = collect($res->json('data'))->firstWhere('key', 'bkash');
        $this->assertFalse($bkash['configured']);
        $this->assertSame(['App key', 'App secret', 'Username', 'Password'], $bkash['missing']);
        $this->assertSame('BDT', $bkash['currency']);
        $this->assertTrue($bkash['sandbox']);
        $ssl = collect($res->json('data'))->firstWhere('key', 'sslcommerz');
        $this->assertTrue($ssl['configured']);
        $this->assertFalse($ssl['enabled']);
        $this->assertSame(0, $ssl['live_subscriptions']);
        $this->assertStringNotContainsString('super-secret-store-pass', $res->getContent());
        $this->assertStringNotContainsString('store-id-value', $res->getContent());
    }

    public function test_cannot_enable_unconfigured_gateway(): void
    {
        $this->patchJson('/api/v1/admin/payment-gateways/bkash', ['enabled' => true])->assertStatus(422)->assertJsonValidationErrors('enabled');
        $this->assertFalse(Settings::get('payments.bkash.enabled'));
        $this->patchJson('/api/v1/admin/payment-gateways/nope', ['enabled' => true])->assertNotFound();
    }

    public function test_toggle_is_audited(): void
    {
        $this->patchJson('/api/v1/admin/payment-gateways/sslcommerz', ['enabled' => true])->assertOk()->assertJsonPath('data.enabled', true);
        $this->assertTrue(Settings::get('payments.sslcommerz.enabled'));
        $this->patchJson('/api/v1/admin/payment-gateways/sslcommerz', ['enabled' => false])->assertOk()->assertJsonPath('data.enabled', false);

        $this->assertSame(['payment_gateway.enabled', 'payment_gateway.disabled'], AuditLog::whereIn('action', ['payment_gateway.enabled', 'payment_gateway.disabled'])->orderBy('id')->pluck('action')->all());
    }

    public function test_switching_off_is_always_allowed(): void
    {
        Settings::put('payments.bkash.enabled', true);

        $this->patchJson('/api/v1/admin/payment-gateways/bkash', ['enabled' => false])->assertOk();
        $this->assertFalse(Settings::get('payments.bkash.enabled'));
    }

    public function test_test_connection_reports_failure_without_secrets(): void
    {
        Http::fake(['*' => Http::response(['status' => 'FAILED', 'failedreason' => 'Store Credential Error'])]);

        $res = $this->postJson('/api/v1/admin/payment-gateways/sslcommerz/test')->assertOk()
            ->assertJsonPath('ok', false);
        $this->assertStringContainsString('Store Credential Error', $res->json('message'));
        $this->assertStringNotContainsString('super-secret-store-pass', $res->getContent());

        $this->postJson('/api/v1/admin/payment-gateways/bkash/test')->assertOk()->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'Fill in: App key, App secret, Username, Password.');
    }

    public function test_plan_bdt_prices_save_and_free_plan_refuses(): void
    {
        $pro = Plan::where('code', 'pro')->first();

        $this->patchJson("/api/v1/admin/plans/{$pro->id}", ['price_bdt_month' => 250000, 'price_bdt_year' => null])->assertOk()
            ->assertJsonPath('data.price_bdt_month', 250000)->assertJsonPath('data.price_bdt_year', null);
        $this->assertSame(250000, $pro->refresh()->bdtPrice('month'));

        $free = Plan::where('code', 'free')->first();
        $this->patchJson("/api/v1/admin/plans/{$free->id}", ['price_bdt_month' => 100])->assertStatus(422)->assertJsonValidationErrors('price_bdt_month');
        $this->patchJson("/api/v1/admin/plans/{$pro->id}", ['price_bdt_month' => -5])->assertStatus(422);
    }

    public function test_lists_local_invoices_and_subscriptions(): void
    {
        [, $ws] = $this->userWithWorkspace();
        $container = $this->makeContainer($ws);
        $plan = Plan::where('code', 'pro')->first();
        $sub = GatewaySubscription::create([
            'container_id' => $container->id, 'workspace_id' => $ws->id, 'plan_id' => $plan->id, 'interval' => 'month',
            'gateway' => 'bkash', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'active',
            'current_period_start' => now(), 'current_period_end' => now()->addMonth(),
        ]);
        GatewayInvoice::create([
            'gateway_subscription_id' => $sub->id, 'workspace_id' => $ws->id, 'container_id' => $container->id,
            'plan_id' => $plan->id, 'interval' => 'month', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'paid',
            'period_start' => now(), 'period_end' => now()->addMonth(), 'due_at' => now(), 'paid_gateway' => 'bkash',
        ]);

        $this->getJson('/api/v1/admin/gateway-invoices?gateway=bkash&status=paid')->assertOk()
            ->assertJsonPath('data.0.number', 'TRK-'.str_pad((string) GatewayInvoice::sole()->id, 6, '0', STR_PAD_LEFT))
            ->assertJsonPath('data.0.workspace.name', $ws->name)
            ->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/admin/gateway-invoices?status=open')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/admin/gateway-subscriptions?gateway=bkash')->assertOk()
            ->assertJsonPath('data.0.container.name', 'Main site')->assertJsonPath('data.0.status', 'active');
        $this->getJson('/api/v1/admin/payment-gateways')->assertJsonPath('data.2.live_subscriptions', 1);
    }

    public function test_search_finds_taka_billing_by_customer_email_and_invoice_number(): void
    {
        $sub = $this->liveTaka();
        $owner = $sub->workspace->owner;
        $invoice = GatewayInvoice::create([
            'gateway_subscription_id' => $sub->id, 'workspace_id' => $sub->workspace_id, 'container_id' => $sub->container_id,
            'plan_id' => $sub->plan_id, 'interval' => 'month', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'paid',
            'period_start' => now(), 'period_end' => now()->addMonth(), 'due_at' => now(), 'paid_gateway' => null,
        ]);
        $other = $this->liveTaka();

        $this->getJson('/api/v1/admin/gateway-subscriptions?q='.urlencode($owner->email))->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $sub->id);
        $this->getJson('/api/v1/admin/gateway-invoices?q='.$invoice->number)->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $invoice->id);
        $this->getJson('/api/v1/admin/gateway-subscriptions?q='.urlencode($other->workspace->name))->assertOk()
            ->assertJsonPath('data.0.id', $other->id);
        $this->getJson('/api/v1/admin/gateway-invoices?q=nobody-matches-this')->assertOk()->assertJsonPath('meta.total', 0);
    }

    private function liveTaka(): GatewaySubscription
    {
        [, $ws] = $this->userWithWorkspace();
        $container = $this->makeContainer($ws, 'eu', 'pro');

        return GatewaySubscription::create([
            'container_id' => $container->id, 'workspace_id' => $ws->id, 'plan_id' => Plan::where('code', 'pro')->value('id'), 'interval' => 'month',
            'gateway' => 'bkash', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'active',
            'current_period_start' => now(), 'current_period_end' => now()->addMonth(),
        ]);
    }

    public function test_customer_paying_through_a_gateway_cannot_be_deleted(): void
    {
        $sub = $this->liveTaka();

        $this->deleteJson("/api/v1/admin/customers/{$sub->workspace_id}")->assertUnprocessable();
    }

    public function test_an_account_paying_through_a_gateway_cannot_be_comped(): void
    {
        $sub = $this->liveTaka();

        $this->postJson("/api/v1/admin/customers/{$sub->workspace_id}/comp", ['plan' => 'business', 'until' => now()->addMonth()->toDateString()])
            ->assertUnprocessable();
    }
}
