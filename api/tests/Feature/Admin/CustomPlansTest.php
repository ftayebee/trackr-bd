<?php

namespace Tests\Feature\Admin;

use App\Models\Container;
use App\Models\Plan;
use App\Models\PlanRequest;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\CustomPlanOffered;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Custom plans: a hidden plan offered to chosen customers, and the pricing page's request form. */
class CustomPlansTest extends TestCase
{
    private const BKASH = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

    private User $owner;

    private Workspace $ws;

    private Container $container;

    private Plan $custom;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        config(['payments.gateways.bkash' => ['sandbox' => true, 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p']]);
        Settings::put('payments.bkash.enabled', true);
        Http::fake([
            self::BKASH.'/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'tok']),
            self::BKASH.'/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'TR1', 'bkashURL' => 'https://bkash.test/pay']),
        ]);
        [$this->owner, $this->ws] = $this->userWithWorkspace();
        $this->ws->forceFill(['billing_phone' => '01712345678'])->save();
        $this->container = $this->makeContainer($this->ws);
        $this->custom = Plan::create([
            'code' => 'acme_custom', 'name' => 'Acme custom', 'request_limit' => 30_000_000, 'domain_limit' => 25,
            'log_retention_days' => 30, 'replicas' => 3, 'features' => ['logs'], 'public' => false, 'sort' => 99, 'price_bdt_month' => 1_800_000,
        ]);
    }

    private function available(User $user, Container $container): array
    {
        return collect($this->actingAs($user)->getJson("/api/v1/workspaces/{$container->workspace_id}/plan")->assertOk()->json('available'))
            ->pluck('code')->all();
    }

    private function buy(User $user, Container $container)
    {
        return $this->actingAs($user)->postJson("/api/v1/workspaces/{$container->workspace_id}/plan/checkout", ['plan' => 'acme_custom', 'interval' => 'month', 'gateway' => 'bkash']);
    }

    public function test_a_hidden_plan_cannot_be_seen_or_bought_until_it_is_offered(): void
    {
        $this->assertNotContains('acme_custom', $this->available($this->owner, $this->container));
        $this->buy($this->owner, $this->container)->assertUnprocessable()->assertJsonValidationErrors('plan');
        $this->assertNotContains('acme_custom', collect($this->getJson('/api/v1/plans')->json('data'))->pluck('code'));
    }

    public function test_an_offered_plan_shows_for_that_customer_only_and_can_be_bought(): void
    {
        $this->actingAs($this->platformAdmin())->postJson("/api/v1/admin/plans/{$this->custom->id}/offers", ['workspace_id' => $this->ws->id])
            ->assertOk()->assertJsonPath('data.offered_to.0.id', $this->ws->id);
        Notification::assertSentTo($this->owner, CustomPlanOffered::class);

        $billing = $this->actingAs($this->owner)->getJson("/api/v1/workspaces/{$this->container->workspace_id}/plan")->json('available');
        $this->assertTrue(collect($billing)->firstWhere('code', 'acme_custom')['custom']);
        $this->buy($this->owner, $this->container)->assertOk()->assertJsonPath('redirect_url', 'https://bkash.test/pay');

        [$other, $otherWs] = $this->userWithWorkspace('Grace Hopper');
        $otherContainer = $this->makeContainer($otherWs);
        $this->assertNotContains('acme_custom', $this->available($other, $otherContainer));
        $this->buy($other, $otherContainer)->assertUnprocessable();
        // Still hidden from the public price list.
        $this->assertNotContains('acme_custom', collect($this->getJson('/api/v1/plans')->json('data'))->pluck('code'));
    }

    public function test_withdrawing_an_offer_hides_the_plan_again(): void
    {
        $admin = $this->platformAdmin();
        $this->actingAs($admin)->postJson("/api/v1/admin/plans/{$this->custom->id}/offers", ['workspace_id' => $this->ws->id, 'notify' => false])->assertOk();
        Notification::assertNothingSent();
        $this->actingAs($admin)->deleteJson("/api/v1/admin/plans/{$this->custom->id}/offers/{$this->ws->id}")
            ->assertOk()->assertJsonCount(0, 'data.offered_to');

        $this->assertNotContains('acme_custom', $this->available($this->owner, $this->container));
    }

    public function test_retired_plans_cannot_be_bought_by_someone_not_on_them(): void
    {
        Plan::where('code', 'pro')->update(['retired_at' => now()]);
        $this->actingAs($this->owner)->postJson("/api/v1/workspaces/{$this->container->workspace_id}/plan/checkout", ['plan' => 'pro', 'interval' => 'month', 'gateway' => 'bkash'])
            ->assertUnprocessable()->assertJsonValidationErrors('plan');
    }

    public function test_free_and_retired_plans_cannot_be_offered(): void
    {
        $free = Plan::where('code', 'free')->first();
        $this->actingAs($this->platformAdmin())->postJson("/api/v1/admin/plans/{$free->id}/offers", ['workspace_id' => $this->ws->id])
            ->assertUnprocessable();
    }

    public function test_anyone_can_request_a_custom_plan_and_it_is_tied_to_their_account(): void
    {
        $this->postJson('/api/v1/plan-requests', [
            'name' => 'Ada', 'email' => $this->owner->email, 'phone' => '+880 1712-345678', 'company' => 'Acme',
            'website' => 'acme.com.bd', 'monthly_requests' => 30_000_000, 'domains' => 25, 'message' => 'We run 25 stores and need more traffic.',
        ])->assertCreated();

        $request = PlanRequest::sole();
        $this->assertSame('new', $request->status);
        $this->assertSame($this->owner->id, $request->user_id);
        $this->assertSame($this->ws->id, $request->workspace_id);
    }

    public function test_the_honeypot_drops_bots_silently(): void
    {
        $this->postJson('/api/v1/plan-requests', ['name' => 'Bot', 'email' => 'bot@example.com', 'message' => 'Buy cheap things now!!', 'fax' => 'x'])->assertCreated();
        $this->assertSame(0, PlanRequest::count());
    }

    public function test_a_request_needs_a_name_email_and_message(): void
    {
        $this->postJson('/api/v1/plan-requests', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'message']);
    }

    public function test_admins_work_the_inbox_and_offering_the_plan_marks_the_request_won(): void
    {
        $this->postJson('/api/v1/plan-requests', ['name' => 'Ada', 'email' => $this->owner->email, 'message' => 'We need 30M requests a month.'])->assertCreated();
        $request = PlanRequest::sole();
        $admin = $this->platformAdmin();

        $this->actingAs($admin)->getJson('/api/v1/admin/plan-requests?status=new')
            ->assertOk()->assertJsonPath('data.0.email', $this->owner->email)->assertJsonPath('counts.new', 1);
        $this->actingAs($admin)->patchJson("/api/v1/admin/plan-requests/{$request->id}", ['status' => 'contacted', 'admin_note' => 'Called them'])
            ->assertOk()->assertJsonPath('data.status', 'contacted');
        $this->assertNotNull($request->fresh()->handled_at);

        $this->actingAs($admin)->postJson("/api/v1/admin/plans/{$this->custom->id}/offers", ['workspace_id' => $this->ws->id, 'plan_request_id' => $request->id])->assertOk();
        $this->assertSame('won', $request->fresh()->status);
        $this->assertSame($this->custom->id, $request->fresh()->plan_id);
    }

    public function test_customers_cannot_reach_the_inbox(): void
    {
        $this->actingAs($this->owner)->getJson('/api/v1/admin/plan-requests')->assertForbidden();
    }
}
