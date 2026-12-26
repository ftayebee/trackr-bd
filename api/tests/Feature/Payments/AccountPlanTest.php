<?php

namespace Tests\Feature\Payments;

use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Usage\LimitEvaluator;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** One plan per customer account: it covers every container, and requests are one pool. */
class AccountPlanTest extends TestCase
{
    private const BKASH = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

    private User $owner;

    private Workspace $ws;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        [$this->owner, $this->ws] = $this->userWithWorkspace();
    }

    public function test_requests_of_every_container_share_one_pool_and_going_over_blocks_them_all(): void
    {
        Plan::where('code', 'free')->update(['request_limit' => 1000, 'container_limit' => 2]);
        $a = $this->makeContainer($this->ws);
        $b = $this->makeContainer($this->ws);
        DB::table('usage_hourly')->insert([
            ['container_id' => $a->id, 'hour' => now()->startOfHour(), 'requests' => 600],
            ['container_id' => $b->id, 'hour' => now()->startOfHour(), 'requests' => 300],
        ]);

        app(LimitEvaluator::class)->evaluate($this->ws->fresh());
        $this->assertSame('warn_80', $this->ws->fresh()->limit_state);
        $this->assertSame(900, (int) $this->ws->fresh()->period_requests);

        DB::table('usage_hourly')->where('container_id', $b->id)->update(['requests' => 500]);
        app(LimitEvaluator::class)->evaluate($this->ws->fresh());

        $this->assertSame(['blocked', 'blocked'], [$a->fresh()->limit_state, $b->fresh()->limit_state]);
        $this->assertSame(500, (int) $b->fresh()->period_requests, 'each container keeps its own share for the breakdown');
        $this->actingAs($this->owner)->getJson("/api/v1/containers/{$a->id}")->assertOk()
            ->assertJsonPath('data.usage.requests', 1100)->assertJsonPath('data.usage.container_requests', 600)
            ->assertJsonPath('data.usage.limit', 1000);
    }

    public function test_a_new_container_past_the_plan_limit_is_refused_with_an_upgrade_message(): void
    {
        $this->makeContainer($this->ws, 'eu', 'plus');
        $this->makeContainer($this->ws, 'eu', 'plus');
        $this->makeContainer($this->ws, 'eu', 'plus');

        $this->actingAs($this->owner)->postJson("/api/v1/workspaces/{$this->ws->id}/containers", ['name' => 'Fourth', 'region' => 'global'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'container_limit')
            ->assertJsonPath('message', 'Your Plus plan includes 3 containers. Upgrade your plan to add more.');
        $this->assertSame(3, $this->ws->containers()->count());
    }

    public function test_a_new_container_starts_on_the_account_plan_without_asking(): void
    {
        $this->makeContainer($this->ws, 'eu', 'plus');

        $id = $this->actingAs($this->owner)->postJson("/api/v1/workspaces/{$this->ws->id}/containers", ['name' => 'Second', 'region' => 'global'])
            ->assertCreated()->json('data.id');

        $this->assertSame('plus', $this->ws->containers()->find($id)->plan->code);
    }

    public function test_one_taka_payment_puts_every_container_on_the_plan_and_a_second_checkout_is_refused(): void
    {
        config(['payments.gateways.bkash' => ['sandbox' => true, 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p']]);
        Settings::put('payments.bkash.enabled', true);
        Plan::where('code', 'pro')->update(['price_bdt_month' => 250000, 'container_limit' => 2]);
        Plan::where('code', 'free')->update(['container_limit' => 2]);
        $a = $this->makeContainer($this->ws);
        $b = $this->makeContainer($this->ws);
        Http::fake([
            self::BKASH.'/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'tok']),
            self::BKASH.'/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'TR1', 'bkashURL' => 'https://bkash.test/pay']),
            self::BKASH.'/execute' => Http::response(['statusCode' => '0000', 'transactionStatus' => 'Completed', 'trxID' => 'T1', 'amount' => '2500.00', 'currency' => 'BDT']),
        ]);
        $this->actingAs($this->owner);

        $this->postJson("/api/v1/workspaces/{$this->ws->id}/plan/checkout", ['plan' => 'pro', 'interval' => 'month', 'gateway' => 'bkash', 'phone' => '01712345678'])->assertOk();
        $sub = GatewaySubscription::sole();
        $this->assertSame($this->ws->id, $sub->workspace_id);
        $this->assertNull($sub->container_id);
        $tran = $sub->invoices()->sole()->attempts()->sole()->tran_id;
        $this->get("/payments/return/{$tran}?paymentID=TR1&status=success")->assertRedirect();

        $this->assertSame(['pro', 'pro', 'pro'], [$this->ws->fresh()->plan->code, $a->fresh()->plan->code, $b->fresh()->plan->code]);
        $this->postJson("/api/v1/workspaces/{$this->ws->id}/plan/checkout", ['plan' => 'business', 'interval' => 'month', 'gateway' => 'bkash', 'phone' => '01712345678'])
            ->assertStatus(409)->assertJsonPath('message', 'Your account already has a subscription. Change its plan instead.');
        $this->getJson("/api/v1/workspaces/{$this->ws->id}/plan")->assertOk()
            ->assertJsonPath('plan.code', 'pro')->assertJsonPath('containers_count', 2)->assertJsonPath('limits.containers', 2);
    }
}
