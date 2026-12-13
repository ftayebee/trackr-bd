<?php

namespace Tests\Feature\Billing;

use App\Enums\WorkspaceRole;
use App\Models\BillingAccount;
use App\Models\Container;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Admin\WorkspaceSuspension;
use App\Services\Billing\BillingAccounts;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakePaddle;
use Tests\Support\PaddleWebhook;
use Tests\TestCase;

class SubscriptionFlowTest extends TestCase
{
    use PaddleWebhook;

    private FakePaddle $paddle;

    private User $owner;

    private Workspace $ws;

    private Container $container;

    private BillingAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->paddle = FakePaddle::install();
        [$this->owner, $this->ws] = $this->userWithWorkspace();
        $this->container = $this->makeContainer($this->ws, 'eu', 'free');
        $this->account = app(BillingAccounts::class)->forWorkspace($this->ws);
        foreach (['pro' => ['month' => 'pri_pro_m', 'year' => 'pri_pro_y'], 'business' => ['month' => 'pri_biz_m', 'year' => 'pri_biz_y']] as $plan => $ids) {
            foreach ($ids as $interval => $id) {
                PlanPrice::where('plan_id', Plan::where('code', $plan)->value('id'))->where('interval', $interval)->update(['paddle_price_id' => $id]);
            }
        }
        // Paddle echoes subscription updates back as the full entity.
        $this->paddle->on('PATCH /subscriptions/sub_1', fn (Request $r) => ['data' => $this->entity(
            $r['items'][0]['price_id'] ?? Subscription::where('paddle_id', 'sub_1')->first()->items()->value('price_id'),
        )]);
        $this->paddle->on('POST /subscriptions/sub_1/cancel', fn (Request $r) => ['data' => $r['effective_from'] === 'immediately'
            ? $this->entity('pri_pro_m', 'canceled', ['canceled_at' => now()->toIso8601ZuluString()])
            : $this->entity('pri_pro_m', 'active', ['scheduled_change' => ['action' => 'cancel', 'effective_at' => now()->addDays(20)->toIso8601ZuluString(), 'resume_at' => null]])]);
        $this->paddle->on('GET /subscriptions/sub_1', fn () => ['data' => $this->entity('pri_pro_m', 'active', [
            'management_urls' => ['update_payment_method' => 'https://sandbox-buy.paddle.com/update?x=1', 'cancel' => 'https://sandbox-buy.paddle.com/cancel'],
        ])]);
    }

    private function entity(string $price, string $status = 'active', array $extra = []): array
    {
        return $this->paddleSubscription('sub_1', $status, 'ctm_1', $price, [], $extra + ['next_billed_at' => now()->addDays(20)->toIso8601ZuluString()]);
    }

    private function subscribed(string $plan = 'pro', string $price = 'pri_pro_m'): Subscription
    {
        $this->account->customer()->firstOrCreate(['paddle_id' => 'ctm_1'], ['name' => 'Acme', 'email' => $this->account->email]);
        $sub = $this->account->subscriptions()->create([
            'type' => $this->container->subscriptionType(), 'paddle_id' => 'sub_1', 'status' => 'active',
            'next_billed_at' => now()->addDays(20),
        ]);
        $sub->items()->create(['product_id' => 'pro_x', 'price_id' => $price, 'status' => 'active', 'quantity' => 1]);
        $this->container->forceFill(['plan_id' => Plan::where('code', $plan)->value('id'), 'billing_account_id' => $this->account->id])->save();

        return $sub;
    }

    private function url(string $path = ''): string
    {
        return "/api/v1/containers/{$this->container->id}{$path}";
    }

    public function test_checkout_returns_params_with_custom_data_and_subscription_type(): void
    {
        $this->actingAs($this->owner);

        $res = $this->postJson($this->url('/checkout'), ['plan' => 'pro', 'interval' => 'year'])->assertOk();

        $res->assertJsonPath('price_id', 'pri_pro_y')
            ->assertJsonPath('environment', 'sandbox')
            ->assertJsonPath('client_token', config('cashier.client_side_token'))
            ->assertJsonPath('email', $this->owner->email)
            ->assertJsonPath('custom_data.workspace_id', $this->ws->id)
            ->assertJsonPath('custom_data.container_id', $this->container->id)
            ->assertJsonPath('custom_data.plan_id', Plan::where('code', 'pro')->value('id'))
            ->assertJsonPath('custom_data.subscription_type', "container:{$this->container->id}");
        $this->assertStringStartsWith('ctm_', $res->json('customer_id'));
        $this->assertSame($res->json('customer_id'), $this->account->fresh()->customer->paddle_id);
    }

    public function test_checkout_refuses_free_retired_or_unpriced_plans(): void
    {
        $this->actingAs($this->owner);
        Plan::where('code', 'business')->update(['retired_at' => now()]);

        $this->postJson($this->url('/checkout'), ['plan' => 'free', 'interval' => 'month'])->assertUnprocessable();
        $this->postJson($this->url('/checkout'), ['plan' => 'business', 'interval' => 'month'])->assertUnprocessable();
        PlanPrice::where('paddle_price_id', 'pri_pro_y')->update(['paddle_price_id' => null]);
        $this->postJson($this->url('/checkout'), ['plan' => 'pro', 'interval' => 'year'])->assertUnprocessable();
    }

    public function test_checkout_refused_for_viewer_and_developer_roles(): void
    {
        foreach ([WorkspaceRole::Viewer, WorkspaceRole::Developer] as $role) {
            $u = User::factory()->create();
            $this->ws->addMember($u, $role);
            $this->actingAs($u)->postJson($this->url('/checkout'), ['plan' => 'pro', 'interval' => 'month'])->assertForbidden();
        }
        $billing = User::factory()->create();
        $this->ws->addMember($billing, WorkspaceRole::Billing);
        $this->actingAs($billing)->postJson($this->url('/checkout'), ['plan' => 'pro', 'interval' => 'month'])->assertOk();
        $this->actingAs(User::factory()->create())->postJson($this->url('/checkout'), ['plan' => 'pro', 'interval' => 'month'])->assertForbidden();
    }

    public function test_checkout_allowed_while_suspended(): void
    {
        app(WorkspaceSuspension::class)->suspend($this->ws, 'Unpaid', $this->platformAdmin());

        $this->actingAs($this->owner)->postJson($this->url('/checkout'), ['plan' => 'pro', 'interval' => 'month'])->assertOk();
    }

    public function test_checkout_409_when_already_subscribed(): void
    {
        $this->subscribed();

        $this->actingAs($this->owner)->postJson($this->url('/checkout'), ['plan' => 'business', 'interval' => 'month'])
            ->assertStatus(409)->assertJsonPath('error', 'already_subscribed');
    }

    public function test_upgrade_swaps_prorated_immediately(): void
    {
        $this->subscribed();

        $this->actingAs($this->owner)->postJson($this->url('/change-plan'), ['plan' => 'business', 'interval' => 'month'])->assertOk()
            ->assertJsonPath('plan.code', 'business');

        $patch = $this->paddle->sent('PATCH /subscriptions/sub_1')[0];
        $this->assertSame('prorated_immediately', $patch['proration_billing_mode']);
        $this->assertSame('pri_biz_m', $patch['items'][0]['price_id']);
        $this->assertSame('business', $this->container->fresh()->plan->code);
    }

    public function test_downgrade_is_scheduled_and_applied_by_command(): void
    {
        $sub = $this->subscribed('business', 'pri_biz_m');

        $this->actingAs($this->owner)->postJson($this->url('/change-plan'), ['plan' => 'pro', 'interval' => 'month'])->assertOk()
            ->assertJsonPath('plan.code', 'business')
            ->assertJsonPath('scheduled.plan.code', 'pro');
        $this->assertCount(0, $this->paddle->sent('PATCH /subscriptions/sub_1'));
        $this->assertSame('pri_pro_m', $sub->fresh()->scheduled_price_id);

        $this->artisan('billing:apply-scheduled')->assertSuccessful();
        $this->assertCount(0, $this->paddle->sent('PATCH /subscriptions/sub_1'), 'not due yet');

        $this->travel(20)->days();
        $this->artisan('billing:apply-scheduled')->assertSuccessful();

        $patch = $this->paddle->sent('PATCH /subscriptions/sub_1')[0];
        $this->assertSame('full_next_billing_period', $patch['proration_billing_mode']);
        $this->assertSame('pri_pro_m', $patch['items'][0]['price_id']);
        $this->assertNull($sub->fresh()->scheduled_price_id);
        $this->assertSame('pro', $this->container->fresh()->plan->code);
    }

    public function test_change_to_free_cancels_at_period_end(): void
    {
        $this->subscribed();

        $this->actingAs($this->owner)->postJson($this->url('/change-plan'), ['plan' => 'free'])->assertOk()
            ->assertJsonPath('plan.code', 'pro');

        $this->assertSame('next_billing_period', $this->paddle->sent('POST /subscriptions/sub_1/cancel')[0]['effective_from']);
    }

    public function test_cancel_at_period_end_and_undo(): void
    {
        $sub = $this->subscribed();
        $this->actingAs($this->owner);

        $this->postJson($this->url('/cancel'))->assertOk()->assertJsonPath('plan.code', 'pro');
        $this->assertNotNull($this->getJson($this->url('/billing'))->json('cancel_at'));
        $this->assertSame('next_billing_period', $this->paddle->sent('POST /subscriptions/sub_1/cancel')[0]['effective_from']);

        $this->postJson($this->url('/resume-subscription'))->assertOk()->assertJsonPath('cancel_at', null);
        $patch = $this->paddle->sent('PATCH /subscriptions/sub_1')[0];
        $this->assertArrayHasKey('scheduled_change', $patch->data());
        $this->assertNull($patch['scheduled_change']);
        $this->assertNull($sub->fresh()->ends_at);
    }

    public function test_payment_method_url(): void
    {
        $this->subscribed();

        $this->actingAs($this->owner)->getJson($this->url('/payment-method-url'))->assertOk()
            ->assertJsonPath('url', 'https://sandbox-buy.paddle.com/update?x=1');
    }

    public function test_delete_container_cancels_subscription_now(): void
    {
        $this->subscribed();

        $this->actingAs($this->owner)->deleteJson($this->url())->assertNoContent();

        $this->assertSame('immediately', $this->paddle->sent('POST /subscriptions/sub_1/cancel')[0]['effective_from']);
        $this->assertSame('canceled', Subscription::where('paddle_id', 'sub_1')->value('status'));
    }

    public function test_delete_container_stops_when_paddle_cannot_cancel(): void
    {
        $this->subscribed();
        $this->paddle->failNext(500, 'Paddle is down');

        $this->actingAs($this->owner)->deleteJson($this->url())->assertStatus(502);

        $this->assertNotNull(Container::find($this->container->id));
    }

    public function test_billing_endpoint_shape(): void
    {
        $sub = $this->subscribed();
        $this->actingAs($this->owner);

        $res = $this->getJson($this->url('/billing'))->assertOk();

        $res->assertJsonPath('plan.code', 'pro')
            ->assertJsonPath('interval', 'month')
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('next_amount_cents', 900)
            ->assertJsonPath('scheduled', null)
            ->assertJsonPath('cancel_at', null)
            ->assertJsonPath('past_due', false)
            ->assertJsonPath('comped_until', null)
            ->assertJsonPath('can_manage', true);
        $this->assertNotNull($res->json('next_billed_at'));
        $available = collect($res->json('available'));
        $this->assertSame(['free', 'pro', 'plus', 'business'], $available->pluck('code')->all());
        $this->assertSame(4900, $available->firstWhere('code', 'business')['prices']['month']['amount_cents']);

        $viewer = User::factory()->create();
        $this->ws->addMember($viewer, WorkspaceRole::Viewer);
        $this->actingAs($viewer)->getJson($this->url('/billing'))->assertOk()->assertJsonPath('can_manage', false);
    }

    public function test_billing_endpoint_for_free_container(): void
    {
        $this->actingAs($this->owner)->getJson($this->url('/billing'))->assertOk()
            ->assertJsonPath('plan.code', 'free')
            ->assertJsonPath('status', null)
            ->assertJsonPath('interval', null);
    }

    public function test_webhook_records_next_billed_at(): void
    {
        $this->account->customer()->create(['paddle_id' => 'ctm_1', 'name' => 'Acme', 'email' => $this->account->email]);
        $next = now()->addMonth()->startOfSecond();

        $this->paddleWebhook('subscription.created', $this->paddleSubscription('sub_1', 'active', 'ctm_1', 'pri_pro_m', [
            'workspace_id' => $this->ws->id, 'container_id' => $this->container->id, 'subscription_type' => $this->container->subscriptionType(),
        ], ['next_billed_at' => $next->toIso8601ZuluString()]))->assertOk();

        $this->assertTrue($next->eq(Subscription::where('paddle_id', 'sub_1')->first()->next_billed_at));
    }

    public function test_admin_change_plan_with_proration_choice(): void
    {
        $sub = $this->subscribed();
        $this->actingAs($this->platformAdmin());

        $this->postJson("/api/v1/admin/subscriptions/{$sub->id}/change-plan", ['plan' => 'business', 'interval' => 'month', 'proration' => 'next_period'])->assertOk()
            ->assertJsonPath('data.plan.code', 'business');
        $this->assertSame('prorated_next_billing_period', $this->paddle->sent('PATCH /subscriptions/sub_1')[0]['proration_billing_mode']);

        $this->postJson("/api/v1/admin/subscriptions/{$sub->id}/change-plan", ['plan' => 'pro', 'interval' => 'year', 'proration' => 'now'])->assertOk();
        $this->assertSame('prorated_immediately', $this->paddle->sent('PATCH /subscriptions/sub_1')[1]['proration_billing_mode']);
        $this->assertSame('pro', $this->container->fresh()->plan->code);
        $this->assertDatabaseHas('audit_logs', ['action' => 'subscription.plan_changed']);
    }

    public function test_admin_cancel_now(): void
    {
        $sub = $this->subscribed();
        $this->actingAs($this->platformAdmin());

        $this->postJson("/api/v1/admin/subscriptions/{$sub->id}/cancel", ['when' => 'now'])->assertOk()->assertJsonPath('data.status', 'canceled');

        $this->assertSame('free', $this->container->fresh()->plan->code);
        $this->assertDatabaseHas('audit_logs', ['action' => 'subscription.canceled']);
    }

    public function test_admin_subscriptions_list_and_customer_mrr(): void
    {
        $sub = $this->subscribed();
        $this->actingAs($this->platformAdmin());

        $row = $this->getJson('/api/v1/admin/subscriptions?status=active')->assertOk()->json('data.0');
        $this->assertSame($sub->id, $row['id']);
        $this->assertSame('pro', $row['plan']['code']);
        $this->assertSame('month', $row['interval']);
        $this->assertSame(900, $row['amount_cents']);
        $this->assertSame(900, $row['mrr_cents']);
        $this->assertSame($this->container->id, $row['container']['id']);
        $this->assertSame($this->ws->id, $row['customer']['id']);
        $this->assertSame('https://sandbox-vendors.paddle.com/subscriptions-v2/sub_1', $row['paddle_url']);
        $this->assertCount(0, $this->getJson('/api/v1/admin/subscriptions?status=canceled')->json('data'));
        $this->assertCount(1, $this->getJson('/api/v1/admin/subscriptions?q='.urlencode($this->ws->name))->json('data'));

        $customer = collect($this->getJson('/api/v1/admin/customers')->json('data'))->firstWhere('id', $this->ws->id);
        $this->assertSame(900, $customer['mrr_cents']);
        $this->assertSame(1, $customer['paid_containers']);
        $this->getJson("/api/v1/admin/customers/{$this->ws->id}")->assertJsonPath('data.subscriptions.0.paddle_id', 'sub_1');
        $this->getJson("/api/v1/admin/containers/{$this->container->id}")->assertJsonPath('data.subscription.paddle_id', 'sub_1');
    }

    public function test_admin_delete_container_cancels_subscription_now(): void
    {
        $this->subscribed();

        $this->actingAs($this->platformAdmin())->deleteJson("/api/v1/admin/containers/{$this->container->id}")->assertNoContent();

        $this->assertSame('immediately', $this->paddle->sent('POST /subscriptions/sub_1/cancel')[0]['effective_from']);
        $this->assertSame('canceled', Subscription::where('paddle_id', 'sub_1')->value('status'));
        $this->assertNull(Container::find($this->container->id));
    }

    public function test_admin_delete_container_stops_when_paddle_cannot_cancel(): void
    {
        $this->subscribed();
        $this->paddle->failNext(500, 'Paddle is down');

        $this->actingAs($this->platformAdmin())->deleteJson("/api/v1/admin/containers/{$this->container->id}")->assertStatus(502);

        $this->assertNotNull(Container::find($this->container->id));
    }
}
