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
use App\Notifications\PaymentFailed;
use App\Services\Admin\WorkspaceSuspension;
use App\Services\Billing\BillingAccounts;
use App\Services\Billing\SubscriptionMapper;
use App\Support\PlatformEvents;
use App\Support\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakePaddle;
use Tests\Support\PaddleWebhook;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use PaddleWebhook;

    private FakePaddle $paddle;

    private Workspace $ws;

    private Container $container;

    private BillingAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->paddle = FakePaddle::install();
        [, $this->ws] = $this->userWithWorkspace();
        $this->container = $this->makeContainer($this->ws, 'eu', 'free');
        $this->account = app(BillingAccounts::class)->forWorkspace($this->ws);
        $this->account->customer()->create(['paddle_id' => 'ctm_1', 'name' => 'Acme', 'email' => $this->account->email]);
        $this->priceId('pro', 'month', 'pri_pro_m');
        $this->priceId('business', 'month', 'pri_biz_m');
    }

    private function priceId(string $plan, string $interval, string $id): void
    {
        PlanPrice::where('plan_id', Plan::where('code', $plan)->value('id'))->where('interval', $interval)->update(['paddle_price_id' => $id]);
    }

    private function custom(?Container $c = null, ?Workspace $w = null): array
    {
        $c ??= $this->container;

        return ['workspace_id' => ($w ?? $c->workspace)->id, 'container_id' => $c->id, 'plan_id' => Plan::where('code', 'pro')->value('id'), 'subscription_type' => "workspace:{$c->workspace_id}"];
    }

    private function subscribe(string $price = 'pri_pro_m', ?string $at = null): void
    {
        $this->paddleWebhook('subscription.created', $this->paddleSubscription('sub_1', 'active', 'ctm_1', $price, $this->custom()), occurredAt: $at)->assertOk();
    }

    private function events(): array
    {
        return DB::table('notification_deliveries')->pluck('event')->all();
    }

    private function routeAllEventsToWebhook(): void
    {
        $this->actingAs($this->platformAdmin());
        $id = $this->postJson('/api/v1/admin/notifications/channels', ['type' => 'webhook', 'name' => 'ops', 'config' => ['url' => 'https://ops.example.test/hook']])->json('data.id');
        $this->putJson('/api/v1/admin/notifications/routes', ['routes' => collect(PlatformEvents::EVENTS)->map(fn () => [$id])->all()])->assertOk();
        auth()->forgetGuards();
    }

    public function test_admins_hear_of_a_new_paddle_subscription_once_not_on_every_event(): void
    {
        $this->routeAllEventsToWebhook();
        $this->subscribe();
        $this->paddleWebhook('subscription.updated', $this->paddleSubscription('sub_1', 'active', 'ctm_1', 'pri_pro_m', $this->custom()))->assertOk();

        $created = DB::table('notification_deliveries')->where('event', 'subscription.created')->get();
        $this->assertCount(1, $created);
        $this->assertStringContainsString($this->ws->name.': Pro (paddle)', json_decode($created[0]->payload, true)['summary']);
    }

    public function test_subscription_created_sets_container_plan(): void
    {
        $this->subscribe();

        $this->assertSame('pro', $this->container->fresh()->plan->code);
        $sub = Subscription::where('paddle_id', 'sub_1')->sole();
        $this->assertSame("workspace:{$this->container->workspace_id}", $sub->type);
        $this->assertTrue($sub->billable->is($this->account));
        $this->assertSame(1, DB::table('webhook_events')->count());
    }

    public function test_replayed_event_is_ignored(): void
    {
        $this->subscribe();
        $data = $this->paddleSubscription('sub_1', 'canceled', 'ctm_1', 'pri_pro_m', $this->custom(), ['canceled_at' => now()->toIso8601ZuluString()]);

        $this->paddleWebhook('subscription.canceled', $data, 'evt_same')->assertOk();
        $this->container->forceFill(['plan_id' => Plan::where('code', 'pro')->value('id')])->save();
        $this->paddleWebhook('subscription.canceled', $data, 'evt_same')->assertOk();

        $this->assertSame('pro', $this->container->fresh()->plan->code);
        $this->assertSame(1, DB::table('webhook_events')->where('event_id', 'evt_same')->count());
    }

    public function test_older_event_does_not_override_newer(): void
    {
        $this->subscribe(at: now()->subMinutes(10)->toIso8601ZuluString());
        $this->paddleWebhook('subscription.updated', $this->paddleSubscription('sub_1', 'active', 'ctm_1', 'pri_biz_m', $this->custom()), occurredAt: now()->toIso8601ZuluString())->assertOk();
        $this->assertSame('business', $this->container->fresh()->plan->code);

        $this->paddleWebhook('subscription.updated', $this->paddleSubscription('sub_1', 'past_due', 'ctm_1', 'pri_pro_m', $this->custom()), occurredAt: now()->subMinutes(5)->toIso8601ZuluString())->assertOk();

        $this->assertSame('business', $this->container->fresh()->plan->code);
        $this->assertNull($this->container->workspace->fresh()->billing_state);
        $this->assertSame('active', Subscription::where('paddle_id', 'sub_1')->value('status'));
    }

    public function test_custom_data_for_foreign_container_is_ignored(): void
    {
        [, $victimWs] = $this->userWithWorkspace();
        $victim = $this->makeContainer($victimWs, 'eu', 'business');

        // Claimed workspace does not own the container.
        $this->paddleWebhook('subscription.created', $this->paddleSubscription('sub_x', 'active', 'ctm_1', 'pri_pro_m', $this->custom($victim, $this->ws)))->assertOk();
        // Claimed workspace is right, but the payer is not that workspace's billing account.
        $this->paddleWebhook('subscription.created', $this->paddleSubscription('sub_y', 'active', 'ctm_1', 'pri_pro_m', $this->custom($victim)))->assertOk();
        $this->paddleWebhook('subscription.canceled', $this->paddleSubscription('sub_y', 'canceled', 'ctm_1', 'pri_pro_m', $this->custom($victim), ['canceled_at' => now()->toIso8601ZuluString()]))->assertOk();

        $this->assertSame('business', $victim->fresh()->plan->code);
    }

    public function test_subscription_for_deleted_container_is_ignored(): void
    {
        $custom = $this->custom();
        $this->container->delete();

        $this->paddleWebhook('subscription.created', $this->paddleSubscription('sub_1', 'active', 'ctm_1', 'pri_pro_m', $custom))->assertOk();

        $this->assertSame('free', Container::withTrashed()->find($this->container->id)->plan->code);
    }

    public function test_past_due_keeps_plan_and_fires_event(): void
    {
        $this->routeAllEventsToWebhook();
        $this->subscribe();

        $this->paddleWebhook('subscription.past_due', $this->paddleSubscription('sub_1', 'past_due', 'ctm_1', 'pri_pro_m', $this->custom()))->assertOk();

        $c = $this->container->fresh();
        $this->assertSame('pro', $c->plan->code);
        $this->assertSame('past_due', $c->workspace->billing_state);
        $this->assertContains('subscription.past_due', $this->events());

        $this->paddleWebhook('subscription.updated', $this->paddleSubscription('sub_1', 'active', 'ctm_1', 'pri_pro_m', $this->custom()))->assertOk();
        $this->assertNull($this->container->workspace->fresh()->billing_state);
    }

    public function test_canceled_drops_to_free(): void
    {
        $this->routeAllEventsToWebhook();
        $this->subscribe();

        $this->paddleWebhook('subscription.canceled', $this->paddleSubscription('sub_1', 'canceled', 'ctm_1', 'pri_pro_m', $this->custom(), ['canceled_at' => now()->toIso8601ZuluString()]))->assertOk();

        $this->assertSame('free', $this->container->fresh()->plan->code);
        $this->assertContains('subscription.canceled', $this->events());
    }

    public function test_payment_failed_notifies_owner_and_billing_members(): void
    {
        Notification::fake();
        $this->routeAllEventsToWebhook();
        $this->subscribe();
        $billing = User::factory()->create();
        $this->ws->addMember($billing, WorkspaceRole::Billing);
        $dev = User::factory()->create();
        $this->ws->addMember($dev, WorkspaceRole::Developer);

        $this->paddleWebhook('transaction.payment_failed', [
            'id' => 'txn_1', 'status' => 'past_due', 'customer_id' => 'ctm_1', 'subscription_id' => 'sub_1',
            'currency_code' => 'USD', 'invoice_number' => null, 'billed_at' => null, 'custom_data' => $this->custom(),
            'details' => ['totals' => ['total' => '2000', 'tax' => '0']],
        ])->assertOk();

        $this->assertContains('transaction.payment_failed', $this->events());
        Notification::assertSentTo([$this->ws->owner, $billing], PaymentFailed::class);
        Notification::assertNotSentTo($dev, PaymentFailed::class);
    }

    public function test_bad_signature_is_403_and_fires_event(): void
    {
        $this->routeAllEventsToWebhook();

        $this->paddleWebhook('subscription.created', $this->paddleSubscription('sub_1', 'active', 'ctm_1', 'pri_pro_m', $this->custom()), secret: 'wrong')->assertForbidden();

        $this->assertSame('free', $this->container->fresh()->plan->code);
        $this->assertContains('webhook.signature_failed', $this->events());
        $this->assertSame(0, DB::table('webhook_events')->count());
    }

    public function test_billing_accounts_shared_by_email_across_workspaces(): void
    {
        [, $second] = $this->userWithWorkspace();
        $accounts = app(BillingAccounts::class);
        // The first workspace's owner is also in the second one, so their billing account may be shared.
        $second->addMember($this->ws->owner, WorkspaceRole::Billing);

        $a = $accounts->setBillingEmail($second, strtoupper($this->account->email));

        $this->assertTrue($a->is($this->account));
        $this->assertSame($this->account->id, $second->fresh()->billing_account_id);
        $this->assertSame(1, BillingAccount::where('email', $this->account->email)->count());

        $b = $accounts->setBillingEmail($second, 'finance@client.example');
        $this->assertFalse($b->is($this->account));
        $this->assertSame('finance@client.example', $second->fresh()->billingEmail());
    }

    public function test_suspend_pauses_and_unsuspend_resumes_subscriptions(): void
    {
        $this->subscribe();
        $item = [['status' => 'active', 'quantity' => 1, 'price' => ['id' => 'pri_pro_m', 'product_id' => 'pro_test']]];
        $this->paddle->on('POST /subscriptions/sub_1/pause', fn () => ['data' => ['id' => 'sub_1', 'status' => 'paused', 'paused_at' => now()->toIso8601ZuluString(), 'items' => $item]]);
        $this->paddle->on('POST /subscriptions/sub_1/resume', fn () => ['data' => ['id' => 'sub_1', 'status' => 'active', 'paused_at' => null, 'items' => $item]]);
        $admin = $this->platformAdmin();

        app(WorkspaceSuspension::class)->suspend($this->ws, 'Chargeback', $admin);

        $sub = Subscription::where('paddle_id', 'sub_1')->sole();
        $this->assertSame('paused', $sub->status);
        $this->assertTrue((bool) $sub->paused_by_suspension);
        $this->assertSame('immediately', $this->paddle->sent('POST /subscriptions/sub_1/pause')[0]['effective_from']);
        // Paddle's paused webhook must not drop the container to Free.
        $this->paddleWebhook('subscription.paused', $this->paddleSubscription('sub_1', 'paused', 'ctm_1', 'pri_pro_m', $this->custom(), ['paused_at' => now()->toIso8601ZuluString()]))->assertOk();
        $this->assertSame('pro', $this->container->fresh()->plan->code);

        app(WorkspaceSuspension::class)->unsuspend($this->ws->fresh(), $admin);

        $this->assertCount(1, $this->paddle->sent('POST /subscriptions/sub_1/resume'));
        $sub->refresh();
        $this->assertSame('active', $sub->status);
        $this->assertFalse((bool) $sub->paused_by_suspension);
        $this->assertSame('pro', $this->container->fresh()->plan->code);
    }

    public function test_delete_customer_with_active_subscription_is_422(): void
    {
        $this->subscribe();
        $this->actingAs($this->platformAdmin());

        $this->deleteJson("/api/v1/admin/customers/{$this->ws->id}")->assertUnprocessable();
        $this->assertNotNull($this->ws->fresh());
    }

    public function test_comp_refused_while_subscribed(): void
    {
        $this->subscribe();
        $this->actingAs($this->platformAdmin());

        $this->postJson("/api/v1/admin/customers/{$this->container->workspace_id}/comp", [
            'plan' => 'business', 'until' => now()->addMonth()->toDateString(), 'reason' => 'Partner',
        ])->assertUnprocessable();
    }

    public function test_billing_sync_upserts_from_paddle(): void
    {
        $this->paddle->on('GET /subscriptions', fn () => ['data' => [
            $this->paddleSubscription('sub_9', 'active', 'ctm_1', 'pri_biz_m', $this->custom()),
        ], 'meta' => ['pagination' => ['has_more' => false, 'next' => null]]]);
        $this->paddle->on('GET /transactions', function (Request $r) {
            $this->assertArrayHasKey('billed_at[GTE]', $r->data());

            return ['data' => [[
                'id' => 'txn_9', 'status' => 'completed', 'customer_id' => 'ctm_1', 'subscription_id' => 'sub_9',
                'invoice_number' => '123-1', 'currency_code' => 'USD', 'billed_at' => now()->subDay()->toIso8601ZuluString(),
                'details' => ['totals' => ['total' => '10000', 'tax' => '0']],
            ]], 'meta' => ['pagination' => ['has_more' => false, 'next' => null]]];
        });

        $this->artisan('billing:sync')->assertSuccessful();
        $this->artisan('billing:sync')->assertSuccessful();

        $this->assertSame(1, Subscription::where('paddle_id', 'sub_9')->count());
        $this->assertSame('business', $this->container->fresh()->plan->code);
        $this->assertSame(1, DB::table('transactions')->where('paddle_id', 'txn_9')->count());
        $this->assertNotNull(Settings::get('billing.last_sync_at'));
    }

    public function test_paddle_settings_show_presence_not_values(): void
    {
        $this->actingAs($this->platformAdmin());

        $res = $this->getJson('/api/v1/admin/settings')->assertOk();

        $res->assertJsonPath('data.paddle.environment', 'sandbox')
            ->assertJsonPath('data.paddle.api_key', true)
            ->assertJsonPath('data.paddle.client_side_token', true)
            ->assertJsonPath('data.paddle.webhook_secret', true)
            ->assertJsonPath('data.paddle.webhook_url', rtrim(config('app.url'), '/').'/paddle/webhook');
        $this->assertStringNotContainsString((string) config('cashier.api_key'), $res->getContent());
        $this->assertStringNotContainsString((string) config('cashier.webhook_secret'), $res->getContent());
    }

    public function test_customer_detail_shows_billing_block(): void
    {
        $this->subscribe();
        $this->actingAs($this->platformAdmin());

        $this->getJson("/api/v1/admin/customers/{$this->ws->id}")->assertOk()
            ->assertJsonPath('data.billing.email', $this->account->email)
            ->assertJsonPath('data.billing.paddle_customer_id', 'ctm_1')
            ->assertJsonPath('data.billing.active_subscriptions', 1);
    }

    public function test_webhook_that_fails_midway_is_processed_on_retry(): void
    {
        $calls = 0;
        SubscriptionMapper::$planChanged['test-throw'] = function () use (&$calls) {
            if ($calls++ === 0) {
                throw new \RuntimeException('Redis is down');
            }
        };
        try {
            $data = $this->paddleSubscription('sub_1', 'active', 'ctm_1', 'pri_pro_m', $this->custom());
            $this->paddleWebhook('subscription.created', $data, eventId: 'evt_retry')->assertServerError();

            $this->paddleWebhook('subscription.created', $data, eventId: 'evt_retry')->assertOk();
        } finally {
            unset(SubscriptionMapper::$planChanged['test-throw']);
        }

        $this->assertSame('pro', $this->container->fresh()->plan->code);
        $this->assertSame(1, Subscription::where('paddle_id', 'sub_1')->count());
        $this->assertNotNull(DB::table('webhook_events')->where('event_id', 'evt_retry')->value('processed_at'));
    }

    public function test_older_event_in_the_same_second_does_not_override_newer(): void
    {
        $this->subscribe(at: '2027-03-15T11:59:00.000000Z');
        $this->paddleWebhook('subscription.updated', $this->paddleSubscription('sub_1', 'active', 'ctm_1', 'pri_biz_m', $this->custom()), occurredAt: '2027-03-15T12:00:00.900000Z')->assertOk();

        $this->paddleWebhook('subscription.updated', $this->paddleSubscription('sub_1', 'active', 'ctm_1', 'pri_pro_m', $this->custom()), occurredAt: '2027-03-15T12:00:00.100000Z')->assertOk();

        $this->assertSame('business', $this->container->fresh()->plan->code);
    }

    public function test_sync_of_an_ended_subscription_keeps_a_later_comp_and_does_not_alert_again(): void
    {
        $this->subscribe(at: now()->subMinutes(10)->toIso8601ZuluString('microsecond'));
        $canceled = $this->paddleSubscription('sub_1', 'canceled', 'ctm_1', 'pri_pro_m', $this->custom(), ['canceled_at' => now()->toIso8601ZuluString(), 'updated_at' => now()->subMinutes(5)->toIso8601ZuluString()]);
        $this->routeAllEventsToWebhook();
        $this->paddleWebhook('subscription.canceled', $canceled, occurredAt: now()->subMinutes(5)->toIso8601ZuluString('microsecond'))->assertOk();
        $this->assertSame(['subscription.canceled'], $this->events());

        $this->actingAs($this->platformAdmin())->postJson("/api/v1/admin/customers/{$this->container->workspace_id}/comp", ['plan' => 'business'])->assertOk();
        $this->paddle->on('GET /subscriptions*', fn () => ['data' => [$canceled], 'meta' => ['pagination' => ['next' => null, 'has_more' => false]]]);

        $this->artisan('billing:sync')->assertSuccessful();

        $c = $this->container->fresh();
        $this->assertSame('business', $c->plan->code);
        $this->assertNotNull($c->workspace->comped_plan_id);
        $this->assertSame(['subscription.canceled'], $this->events());
    }

    public function test_foreign_subscription_is_not_trusted_as_the_victims(): void
    {
        [$victimOwner, $victimWs] = $this->userWithWorkspace();
        $victim = $this->makeContainer($victimWs, 'eu', 'free');

        // The attacker pays with their own customer but claims the victim's container.
        $this->paddleWebhook('subscription.created', $this->paddleSubscription('sub_x', 'active', 'ctm_1', 'pri_pro_m', $this->custom($victim)))->assertOk();

        $this->assertNull($victim->workspace->fresh()->liveSubscription());
        $this->assertNotSame($victim->workspace->subscriptionType(), Subscription::where('paddle_id', 'sub_x')->value('type'));
        $this->actingAs($victimOwner)->getJson("/api/v1/workspaces/{$victim->workspace_id}/plan")->assertOk()->assertJsonPath('status', null);
    }

    public function test_bad_signatures_alert_admins_once_per_window(): void
    {
        $this->routeAllEventsToWebhook();

        for ($i = 0; $i < 20; $i++) {
            $this->paddleWebhook('subscription.created', ['id' => 'sub_z'], secret: 'wrong-secret')->assertForbidden();
        }

        $this->assertSame(['webhook.signature_failed'], $this->events());
    }

    public function test_admin_paddle_sync_now_succeeds(): void
    {
        $this->paddle->on('GET /subscriptions*', fn () => ['data' => [], 'meta' => ['pagination' => ['next' => null, 'has_more' => false]]]);
        $this->paddle->on('GET /transactions*', fn () => ['data' => [], 'meta' => ['pagination' => ['next' => null, 'has_more' => false]]]);

        $this->actingAs($this->platformAdmin())->postJson('/api/v1/admin/settings/paddle/sync')->assertOk();
    }
}
