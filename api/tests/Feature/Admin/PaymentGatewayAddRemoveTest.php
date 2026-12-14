<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Services\Payments\GatewayRegistry;
use App\Support\Settings;
use Tests\Support\MakesGatewayInvoices;
use Tests\TestCase;

/** Admin → Payment gateways lists the gateways the admin added; "Add payment gateway" and Remove change that list. */
class PaymentGatewayAddRemoveTest extends TestCase
{
    use MakesGatewayInvoices;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->platformAdmin());
        // As api/.env would give: nothing for bKash or EPS, SSLCommerz filled in.
        config(['payments.gateways.bkash' => ['sandbox' => true, 'app_key' => '', 'app_secret' => '', 'username' => '', 'password' => '']]);
        config(['payments.gateways.eps' => ['sandbox' => true, 'username' => '', 'password' => '', 'hash_key' => '', 'merchant_id' => '', 'store_id' => '']]);
        config(['payments.gateways.sslcommerz' => ['sandbox' => true, 'store_id' => 'env-store-id', 'store_password' => 'env-store-pass']]);
        config(['payments.gateways.stripe' => ['secret_key' => '', 'webhook_secret' => '']]);
        config(['services.paddle.api_key' => '', 'services.paddle.webhook_secret' => '', 'services.paddle.client_side_token' => '']);
    }

    private function rows()
    {
        return collect($this->getJson('/api/v1/admin/payment-gateways')->assertOk()->json('data'))->keyBy('key');
    }

    private function liveBkash(): GatewaySubscription
    {
        [, $ws] = $this->userWithWorkspace();
        $container = $this->makeContainer($ws, 'eu', 'pro');

        return GatewaySubscription::create([
            'container_id' => $container->id, 'workspace_id' => $ws->id, 'plan_id' => Plan::where('code', 'pro')->value('id'), 'interval' => 'month',
            'gateway' => 'bkash', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'active',
            'current_period_start' => now(), 'current_period_end' => now()->addMonth(),
        ]);
    }

    public function test_what_works_today_counts_as_added_and_the_rest_does_not(): void
    {
        $rows = $this->rows();

        $this->assertTrue($rows['sslcommerz']['added'], 'keys in .env');
        $this->assertFalse($rows['paddle']['added'], "Paddle's switch is on by default, but nobody switched it on");
        $this->assertFalse($rows['bkash']['added']);
        $this->assertFalse($rows['eps']['added']);
        $this->assertFalse($rows['stripe']['added']);

        $this->liveBkash();
        $this->assertTrue($this->rows()['bkash']['added'], 'customers pay with it');
    }

    public function test_saving_from_the_add_form_adds_the_gateway_switched_off(): void
    {
        $res = $this->putJson('/api/v1/admin/payment-gateways/eps/credentials', ['values' => ['username' => 'merchant']])->assertOk();

        $this->assertTrue($res->json('data.added'));
        $this->assertFalse($res->json('data.switched_on'));
        $this->putJson('/api/v1/admin/payment-gateways/stripe/credentials', [])->assertOk()->assertJsonPath('data.added', true);
    }

    public function test_remove_clears_the_panel_keys_switches_it_off_and_hides_it(): void
    {
        $this->putJson('/api/v1/admin/payment-gateways/sslcommerz/credentials', [
            'values' => ['store_id' => 'panel-store', 'store_password' => 'panel-pass-9999'], 'sandbox' => false,
        ])->assertOk();
        $this->patchJson('/api/v1/admin/payment-gateways/sslcommerz', ['enabled' => true])->assertOk();

        $res = $this->deleteJson('/api/v1/admin/payment-gateways/sslcommerz')->assertOk();

        $this->assertFalse($res->json('data.added'));
        $this->assertFalse($res->json('data.switched_on'));
        $this->assertFalse(Settings::has('payments.sslcommerz.store_password'));
        $this->assertFalse(Settings::has('payments.sslcommerz.sandbox'));
        $this->assertSame('env-store-pass', config('payments.gateways.sslcommerz.store_password'), '.env is the fallback again');
        $this->assertFalse($this->rows()['sslcommerz']['added'], 'stays removed although .env has keys');
        $this->assertSame([], app(GatewayRegistry::class)->enabledFor('BDT'), 'customers no longer see it');

        $this->putJson('/api/v1/admin/payment-gateways/sslcommerz/credentials', [])->assertOk()->assertJsonPath('data.added', true);
    }

    public function test_cannot_remove_a_gateway_customers_pay_with(): void
    {
        $this->liveBkash();

        $this->deleteJson('/api/v1/admin/payment-gateways/bkash')->assertStatus(422)->assertJsonValidationErrors('gateway');
        $this->assertTrue($this->rows()['bkash']['added']);
    }

    public function test_cannot_switch_on_a_gateway_that_is_not_added(): void
    {
        $this->deleteJson('/api/v1/admin/payment-gateways/sslcommerz')->assertOk();

        $this->patchJson('/api/v1/admin/payment-gateways/sslcommerz', ['enabled' => true])->assertStatus(422)->assertJsonValidationErrors('enabled');
        $this->assertFalse((bool) Settings::get('payments.sslcommerz.enabled'));
    }

    public function test_remove_is_audited_and_refuses_unknown_gateways(): void
    {
        $this->putJson('/api/v1/admin/payment-gateways/eps/credentials', ['values' => ['password' => 'eps-secret-1234']])->assertOk();
        $this->deleteJson('/api/v1/admin/payment-gateways/eps')->assertOk();

        $log = AuditLog::where('action', 'payment_gateway.removed')->latest('id')->firstOrFail();
        $this->assertSame('eps', $log->properties['gateway']);
        $this->assertStringNotContainsString('eps-secret-1234', json_encode($log->properties));
        $this->deleteJson('/api/v1/admin/payment-gateways/nope')->assertNotFound();
    }

    public function test_cannot_remove_while_a_payment_with_it_may_still_complete(): void
    {
        // A customer on SSLCommerz's payment page: removing it now would leave their payment unrecorded.
        $attempt = $this->gatewayAttempt('sslcommerz');

        $this->deleteJson('/api/v1/admin/payment-gateways/sslcommerz')->assertStatus(422)->assertJsonValidationErrors('gateway');

        $attempt->forceFill(['created_at' => now()->subDays(2)])->save();
        $attempt->invoice->subscription->forceFill(['created_at' => now()->subDays(2)])->save();
        $this->deleteJson('/api/v1/admin/payment-gateways/sslcommerz')->assertOk();
    }

    public function test_cannot_remove_paddle_right_after_a_checkout_started_with_it(): void
    {
        $log = AuditLog::record('subscription.checkout_started', null, null, ['plan' => 'pro', 'interval' => 'month', 'gateway' => 'paddle']);

        $this->deleteJson('/api/v1/admin/payment-gateways/paddle')->assertStatus(422)->assertJsonValidationErrors('gateway');

        $log->forceFill(['created_at' => now()->subDays(2)])->save();
        $this->deleteJson('/api/v1/admin/payment-gateways/paddle')->assertOk();
    }

    public function test_a_gateway_customers_pay_with_stays_on_the_page_even_after_a_remove(): void
    {
        $this->deleteJson('/api/v1/admin/payment-gateways/sslcommerz')->assertOk();
        $sub = $this->liveBkash();
        $sub->update(['gateway' => 'sslcommerz']); // a checkout that completed after the remove

        $this->assertTrue($this->rows()['sslcommerz']['added']);
    }

    public function test_removing_a_gateway_that_was_never_added_changes_nothing(): void
    {
        $this->deleteJson('/api/v1/admin/payment-gateways/eps')->assertOk()->assertJsonPath('data.added', false);

        $this->assertFalse(Settings::has('payments.eps.added'));
        $this->assertFalse(AuditLog::where('action', 'payment_gateway.removed')->exists());
    }

    public function test_the_page_starts_empty_on_a_fresh_install(): void
    {
        config(['payments.gateways.sslcommerz' => ['sandbox' => true, 'store_id' => '', 'store_password' => '']]);

        $this->assertSame([], $this->rows()->where('added', true)->keys()->all());
    }

    public function test_a_switch_someone_turned_on_counts_as_added(): void
    {
        Settings::put('payments.paddle.enabled', true);

        $this->assertTrue($this->rows()['paddle']['added']);
    }

    public function test_adding_paddle_with_all_its_keys_leaves_it_off_until_switched_on(): void
    {
        $res = $this->putJson('/api/v1/admin/payment-gateways/paddle/credentials', [
            'values' => ['api_key' => 'pdl_apikey_1234', 'webhook_secret' => 'pdl_whsec_5678', 'client_side_token' => 'test_token'],
        ])->assertOk();

        $this->assertTrue($res->json('data.added'));
        $this->assertTrue($res->json('data.configured'));
        $this->assertFalse($res->json('data.switched_on'));
        $this->assertFalse($res->json('data.enabled'), 'customers do not see it yet');
        $this->patchJson('/api/v1/admin/payment-gateways/paddle', ['enabled' => true])->assertOk()->assertJsonPath('data.enabled', true);

        // Editing keys later doesn't switch it off again.
        $this->putJson('/api/v1/admin/payment-gateways/paddle/credentials', ['values' => ['api_key' => 'pdl_apikey_9999']])
            ->assertOk()->assertJsonPath('data.enabled', true);
    }
}
