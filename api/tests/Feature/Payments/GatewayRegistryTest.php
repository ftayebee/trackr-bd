<?php

namespace Tests\Feature\Payments;

use App\Models\Plan;
use App\Services\Billing\SubscriptionMapper;
use App\Services\Billing\WorkspacePlans;
use App\Services\Payments\GatewayRegistry;
use App\Support\Settings;
use Tests\TestCase;

class GatewayRegistryTest extends TestCase
{
    protected function tearDown(): void
    {
        SubscriptionMapper::$planChanged = [];
        parent::tearDown();
    }

    public function test_lists_gateways_in_order_with_currency(): void
    {
        $all = app(GatewayRegistry::class)->all();

        $this->assertSame('paddle', array_key_first($all));
        $order = ['paddle', 'stripe', 'bkash', 'sslcommerz', 'eps'];
        $this->assertSame(array_values(array_intersect($order, array_keys($all))), array_keys($all));
        $this->assertSame('USD', $all['paddle']->currency());
        $this->assertSame('auto', $all['paddle']->renews());
    }

    public function test_unconfigured_gateway_is_never_enabled(): void
    {
        config(['services.paddle.api_key' => '', 'services.paddle.webhook_secret' => '']);
        Settings::put('payments.paddle.enabled', true);
        $registry = app(GatewayRegistry::class);

        $this->assertFalse($registry->enabled('paddle'));
        $this->assertContains('PADDLE_API_KEY', $registry->get('paddle')->missingKeys());
        $this->assertSame([], $registry->enabledFor('USD'));

        config(['services.paddle.api_key' => 'pdl_key', 'services.paddle.webhook_secret' => 'whsec']);
        $this->assertTrue($registry->enabled('paddle'));
        $this->assertSame(['paddle'], $registry->enabledFor('USD'));
    }

    public function test_managed_settings_are_hidden_and_refused(): void
    {
        $this->actingAs($this->platformAdmin());

        $this->getJson('/api/v1/admin/settings')->assertOk()->assertJsonMissingPath('data.payments');
        $this->patchJson('/api/v1/admin/settings', ['payments' => ['paddle' => ['enabled' => false]]])
            ->assertStatus(422);
        $this->assertTrue(Settings::get('payments.paddle.enabled'));
        $this->assertFalse(Settings::get('payments.bkash.enabled'));
    }

    public function test_container_plans_assign_runs_hooks_once(): void
    {
        [, $ws] = $this->userWithWorkspace();
        $container = $this->makeContainer($ws);
        $calls = 0;
        SubscriptionMapper::$planChanged = [function () use (&$calls) {
            $calls++;
        }];
        $pro = Plan::where('code', 'pro')->first();

        app(WorkspacePlans::class)->assign($container->workspace, $pro, ['billing_state' => null]);
        app(WorkspacePlans::class)->assign($container->workspace->refresh(), $pro);

        $this->assertSame(1, $calls);
        $this->assertSame($pro->id, $container->refresh()->plan_id);
    }
}
