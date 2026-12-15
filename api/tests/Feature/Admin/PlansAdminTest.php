<?php

namespace Tests\Feature\Admin;

use App\Models\Plan;
use App\Models\PlanPrice;
use App\Services\Gateway\RouteBus;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakePaddle;
use Tests\TestCase;

class PlansAdminTest extends TestCase
{
    private FakePaddle $paddle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paddle = FakePaddle::install();
        $this->actingAs($this->platformAdmin());
    }

    private function newPlan(array $extra = []): array
    {
        return $this->postJson('/api/v1/admin/plans', [
            'code' => 'agency', 'name' => 'Agency', 'request_limit' => 20_000_000, 'domain_limit' => 50,
            'log_retention_days' => 30, 'replicas' => 3, 'features' => ['logs', 'multi_domain'], ...$extra,
        ])->assertCreated()->json('data');
    }

    public function test_create_plan_creates_paddle_product(): void
    {
        $plan = $this->newPlan();

        $this->assertCount(1, $this->paddle->sent('POST /products'));
        $this->assertSame('Agency', $this->paddle->sent('POST /products')[0]['name']);
        $this->assertSame('saas', $this->paddle->sent('POST /products')[0]['tax_category']);
        $this->assertSame('pro_1', Plan::find($plan['id'])->paddle_product_id);
        $this->assertNull($plan['paddle_sync_error']);
        $this->assertTrue($plan['paddle_active']);
    }

    public function test_set_price_creates_paddle_price(): void
    {
        $plan = $this->newPlan();

        $this->putJson("/api/v1/admin/plans/{$plan['id']}/prices/month", ['amount_cents' => 25000])->assertOk()
            ->assertJsonPath('data.prices.month.amount_cents', 25000)
            ->assertJsonPath('data.prices.month.price_id', 'pri_2');

        $sent = $this->paddle->sent('POST /prices')[0];
        $this->assertSame('pro_1', $sent['product_id']);
        $this->assertSame(['amount' => '25000', 'currency_code' => 'USD'], $sent['unit_price']);
        $this->assertSame(['interval' => 'month', 'frequency' => 1], $sent['billing_cycle']);
    }

    public function test_price_change_creates_new_price_and_archives_old(): void
    {
        $plan = $this->newPlan();
        $this->putJson("/api/v1/admin/plans/{$plan['id']}/prices/month", ['amount_cents' => 25000])->assertOk();
        $old = PlanPrice::where('plan_id', $plan['id'])->where('active', true)->sole();
        // A subscriber on the old price keeps it (Cashier's table is created in Task 8; simulate the reference).
        $subscribedPrice = $old->paddle_price_id;

        $this->putJson("/api/v1/admin/plans/{$plan['id']}/prices/month", ['amount_cents' => 30000])->assertOk()
            ->assertJsonPath('data.prices.month.amount_cents', 30000);

        $this->assertFalse($old->fresh()->active);
        $this->assertSame($subscribedPrice, $old->fresh()->paddle_price_id);
        $archive = $this->paddle->sent("PATCH /prices/{$subscribedPrice}");
        $this->assertCount(1, $archive);
        $this->assertSame('archived', $archive[0]['status']);
        $new = PlanPrice::where('plan_id', $plan['id'])->where('active', true)->sole();
        $this->assertNotSame($subscribedPrice, $new->paddle_price_id);
        $this->assertSame(2, PlanPrice::where('plan_id', $plan['id'])->count());
    }

    public function test_removing_an_interval_archives_it(): void
    {
        $plan = $this->newPlan();
        $this->putJson("/api/v1/admin/plans/{$plan['id']}/prices/year", ['amount_cents' => 250000])->assertOk();

        $this->putJson("/api/v1/admin/plans/{$plan['id']}/prices/year", ['amount_cents' => null])->assertOk()
            ->assertJsonPath('data.prices.year', null);

        $this->assertCount(1, $this->paddle->sent('PATCH /prices/*'));
    }

    public function test_code_is_immutable(): void
    {
        $plan = $this->newPlan();

        $this->patchJson("/api/v1/admin/plans/{$plan['id']}", ['code' => 'renamed'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->patchJson("/api/v1/admin/plans/{$plan['id']}", ['code' => 'agency', 'name' => 'Agency+'])->assertOk()->assertJsonPath('data.name', 'Agency+');
        $this->assertSame('Agency+', $this->paddle->sent('PATCH /products/pro_1')[0]['name']);
    }

    public function test_features_must_be_known(): void
    {
        $this->postJson('/api/v1/admin/plans', [
            'code' => 'x1', 'name' => 'X', 'request_limit' => 1, 'domain_limit' => 1, 'log_retention_days' => 0, 'replicas' => 1,
            'features' => ['grace_period'],
        ])->assertUnprocessable()->assertJsonValidationErrors('features.0');
    }

    public function test_cannot_delete_plan_in_use(): void
    {
        [, $ws] = $this->userWithWorkspace();
        $this->makeContainer($ws, 'eu', 'pro');
        $pro = Plan::where('code', 'pro')->first();

        $this->deleteJson("/api/v1/admin/plans/{$pro->id}")->assertUnprocessable();
        $plan = $this->newPlan();
        $this->deleteJson("/api/v1/admin/plans/{$plan['id']}")->assertNoContent();
        $this->assertNull(Plan::find($plan['id']));
    }

    public function test_retired_plan_hidden_from_catalog_and_default_setting(): void
    {
        $pro = Plan::where('code', 'pro')->first();

        $this->postJson("/api/v1/admin/plans/{$pro->id}/retire")->assertOk()->assertJsonPath('data.retired', true);

        $this->assertNotContains('pro', collect($this->getJson('/api/v1/plans')->json('data'))->pluck('code'));
        $this->patchJson('/api/v1/admin/settings', ['defaults' => ['plan' => 'pro']])->assertUnprocessable();
        $this->postJson("/api/v1/admin/plans/{$pro->id}/unretire")->assertOk()->assertJsonPath('data.retired', false);
        $this->assertContains('pro', collect($this->getJson('/api/v1/plans')->json('data'))->pluck('code'));
    }

    public function test_cannot_retire_free_or_default_plan(): void
    {
        $free = Plan::where('code', 'free')->first();
        $this->postJson("/api/v1/admin/plans/{$free->id}/retire")->assertUnprocessable();

        Settings::put('defaults.plan', 'pro');
        $pro = Plan::where('code', 'pro')->first();
        $this->postJson("/api/v1/admin/plans/{$pro->id}/retire")->assertUnprocessable();
    }

    public function test_sync_error_is_stored_and_fires_event(): void
    {
        Queue::fake();
        $webhook = $this->postJson('/api/v1/admin/notifications/channels', ['type' => 'webhook', 'name' => 'h', 'config' => ['url' => 'https://h.example.test/x']])->json('data.id');
        $this->putJson('/api/v1/admin/notifications/routes', ['routes' => ['paddle.sync_failed' => [$webhook]]]);
        $this->paddle->failNext(400, 'Product name is too long.');

        $plan = $this->newPlan();

        $this->assertSame('Product name is too long.', $plan['paddle_sync_error']);
        $this->assertSame('paddle.sync_failed', DB::table('notification_deliveries')->value('event'));

        $this->postJson("/api/v1/admin/plans/{$plan['id']}/sync")->assertOk()->assertJsonPath('data.paddle_sync_error', null);
    }

    public function test_paddle_switched_off_skips_sync_and_hides_old_error(): void
    {
        $plan = $this->newPlan();
        Plan::find($plan['id'])->forceFill(['paddle_sync_error' => 'Paddle is not configured: set PADDLE_API_KEY in api/.env.'])->save();
        Settings::put('payments.paddle.enabled', false);
        $before = count($this->paddle->sent('POST /products')) + count($this->paddle->sent('POST /prices'));

        $this->getJson("/api/v1/admin/plans/{$plan['id']}")->assertOk()
            ->assertJsonPath('data.paddle_active', false)
            ->assertJsonPath('data.paddle_sync_error', null);
        $this->putJson("/api/v1/admin/plans/{$plan['id']}/prices/month", ['amount_cents' => 25000])->assertOk()
            ->assertJsonPath('data.prices.month.amount_cents', 25000)
            ->assertJsonPath('data.paddle_sync_error', null);
        $this->postJson("/api/v1/admin/plans/{$plan['id']}/sync")->assertOk();
        $this->postJson('/api/v1/admin/plans/sync')->assertOk();

        $this->assertSame($before, count($this->paddle->sent('POST /products')) + count($this->paddle->sent('POST /prices')));
        $this->assertNull(Plan::find($plan['id'])->paddle_sync_error);
    }

    public function test_paddle_without_keys_counts_as_off(): void
    {
        Queue::fake();
        config(['services.paddle.api_key' => '']);

        $plan = $this->newPlan();

        $this->assertFalse($plan['paddle_active']);
        $this->assertNull($plan['paddle_sync_error']);
        $this->assertNull(Plan::find($plan['id'])->paddle_sync_error);
        $this->assertSame(0, DB::table('notification_deliveries')->count());
    }

    public function test_plan_data_says_whether_usd_is_offered(): void
    {
        $pro = Plan::where('code', 'pro')->first();
        $this->getJson("/api/v1/admin/plans/{$pro->id}")->assertOk()->assertJsonPath('data.usd_enabled', true);

        Settings::put('billing.usd_enabled', false);

        $this->getJson("/api/v1/admin/plans/{$pro->id}")->assertOk()->assertJsonPath('data.usd_enabled', false);
        $this->getJson('/api/v1/admin/plans')->assertOk()->assertJsonPath('data.0.usd_enabled', false);
    }

    public function test_free_plan_never_gets_paddle_price(): void
    {
        $free = Plan::where('code', 'free')->first();

        $this->postJson('/api/v1/admin/plans/sync')->assertOk();

        $this->assertNull(PlanPrice::where('plan_id', $free->id)->whereNotNull('paddle_price_id')->first());
        $prices = collect($this->paddle->sent('POST /prices'))->pluck('unit_price.amount')->all();
        $this->assertNotContains('0', $prices);
        $this->assertEqualsCanonicalizing(['900', '9000', '1900', '19000', '4900', '49000'], $prices);
    }

    public function test_catalog_exposes_active_prices(): void
    {
        $this->postJson('/api/v1/admin/plans/sync')->assertOk();

        $pro = collect($this->getJson('/api/v1/plans')->assertOk()->json('data'))->firstWhere('code', 'pro');
        $this->assertSame(900, $pro['prices']['month']['amount_cents']);
        $this->assertStringStartsWith('pri_', $pro['prices']['month']['price_id']);
        $this->assertSame(9000, $pro['prices']['year']['amount_cents']);
        $this->assertArrayNotHasKey('price_monthly_cents', $pro);
    }

    public function test_limit_change_republishes_routes_for_containers_on_plan(): void
    {
        [, $ws] = $this->userWithWorkspace();
        $container = $this->makeContainer($ws, 'eu', 'pro');
        $bus = app(RouteBus::class);
        $before = count($bus->puts);
        $pro = Plan::where('code', 'pro')->first();

        $this->patchJson("/api/v1/admin/plans/{$pro->id}", ['request_limit' => 750_000])->assertOk();

        $this->assertGreaterThan($before, count($bus->puts));
        $this->assertSame($container->builtinHost(), end($bus->puts)[0]);
    }

    public function test_migration_moved_seeded_prices(): void
    {
        $pro = Plan::where('code', 'pro')->first();

        $this->assertSame(900, PlanPrice::where('plan_id', $pro->id)->where('interval', 'month')->where('active', true)->value('amount_cents'));
        $this->assertSame(9000, PlanPrice::where('plan_id', $pro->id)->where('interval', 'year')->where('active', true)->value('amount_cents'));
        $this->assertNotContains('grace_period', Plan::where('code', 'business')->first()->features);
        $this->assertNotContains('soft_block_over_limit', Plan::where('code', 'free')->first()->features);
    }

    public function test_admin_plan_list_counts_containers(): void
    {
        [, $ws] = $this->userWithWorkspace();
        $this->makeContainer($ws, 'eu', 'pro');

        $pro = collect($this->getJson('/api/v1/admin/plans')->assertOk()->json('data'))->firstWhere('code', 'pro');
        $this->assertSame(1, $pro['containers_count']);
    }
}
