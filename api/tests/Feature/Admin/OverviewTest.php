<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Services\Billing\BillingAccounts;
use App\Support\AdminAudit;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OverviewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_overview_counts_and_mrr(): void
    {
        $proId = Plan::where('code', 'pro')->value('id');
        PlanPrice::where('plan_id', $proId)->where('interval', 'month')->update(['amount_cents' => 2000, 'paddle_price_id' => 'pri_pro_m']);
        PlanPrice::where('plan_id', $proId)->where('interval', 'year')->update(['amount_cents' => 20000, 'paddle_price_id' => 'pri_pro_y']);

        [, $ws] = $this->userWithWorkspace();
        [, $old] = $this->userWithWorkspace();
        $old->forceFill(['created_at' => now()->subDays(20)])->save();
        $a = $this->makeContainer($ws, 'eu', 'pro');
        $b = $this->makeContainer($ws, 'eu', 'pro');
        $c = $this->makeContainer($old);
        $c->forceFill(['limit_state' => 'grace'])->save();
        $account = app(BillingAccounts::class)->forWorkspace($ws);
        foreach ([[$a, 'active', 'pri_pro_m'], [$b, 'active', 'pri_pro_y'], [$c, 'past_due', 'pri_pro_m'], [$c, 'canceled', 'pri_pro_m']] as $i => [$container, $status, $price]) {
            $sub = $account->subscriptions()->create(['type' => $container->workspace->subscriptionType(), 'paddle_id' => "sub_{$i}", 'status' => $status]);
            $sub->items()->create(['product_id' => 'pro_1', 'price_id' => $price, 'status' => 'active', 'quantity' => 1]);
        }
        $account->transactions()->create(['paddle_id' => 'txn_1', 'status' => 'completed', 'total' => '2000', 'tax' => '0', 'currency' => 'USD', 'billed_at' => now(), 'workspace_id' => $ws->id]);

        $res = $this->actingAs($this->platformAdmin())->getJson('/api/v1/admin/overview')->assertOk();

        // 2000 monthly + 20000/12 yearly; past_due still counts as recurring, canceled does not.
        $res->assertJsonPath('mrr_cents', 2000 + 1667 + 2000)
            ->assertJsonPath('subscriptions.active', 2)
            ->assertJsonPath('subscriptions.past_due', 1)
            ->assertJsonPath('customers.total', 2)
            ->assertJsonPath('customers.new_7d', 1)
            ->assertJsonPath('customers.new_30d', 2)
            ->assertJsonPath('containers_over_limit', 1)
            ->assertJsonPath('failing_domains', 0)
            ->assertJsonPath('recent_transactions.0.paddle_id', 'txn_1')
            ->assertJsonCount(2, 'recent_signups');
        $this->assertSame(3, array_sum($res->json('containers_by_status')));
    }

    public function test_overview_mrr_monthly_and_yearly_only(): void
    {
        $proId = Plan::where('code', 'pro')->value('id');
        PlanPrice::where('plan_id', $proId)->where('interval', 'month')->update(['amount_cents' => 2000, 'paddle_price_id' => 'pri_pro_m']);
        PlanPrice::where('plan_id', $proId)->where('interval', 'year')->update(['amount_cents' => 20000, 'paddle_price_id' => 'pri_pro_y']);
        [, $ws] = $this->userWithWorkspace();
        $account = app(BillingAccounts::class)->forWorkspace($ws);
        foreach (['pri_pro_m', 'pri_pro_y'] as $i => $price) {
            $c = $this->makeContainer($ws, 'eu', 'pro');
            $sub = $account->subscriptions()->create(['type' => $c->workspace->subscriptionType(), 'paddle_id' => "sub_{$i}", 'status' => 'active']);
            $sub->items()->create(['product_id' => 'pro_1', 'price_id' => $price, 'status' => 'active', 'quantity' => 1]);
        }

        $this->actingAs($this->platformAdmin())->getJson('/api/v1/admin/overview')->assertOk()->assertJsonPath('mrr_cents', 3667);
    }

    public function test_audit_filters(): void
    {
        [$owner, $ws] = $this->userWithWorkspace();
        [, $other] = $this->userWithWorkspace();
        $admin = $this->platformAdmin();
        $this->actingAs($owner);
        AuditLog::record('container.created', null, $ws);
        $this->actingAs($admin);
        AdminAudit::record('workspace.suspended', null, $ws);
        AdminAudit::record('plan.updated');
        AuditLog::record('container.created', null, $other);
        AuditLog::query()->where('action', 'plan.updated')->update(['created_at' => now()->subDays(40)]);

        $get = fn (string $q) => $this->getJson('/api/v1/admin/audit?'.$q)->assertOk();

        $this->assertCount(4, $get('')->json('data'));
        $this->assertSame(['workspace.suspended', 'container.created'], array_column($get('workspace='.$ws->id)->json('data'), 'action'));
        $this->assertSame([$admin->id], array_unique(array_column(array_column($get('actor='.$admin->id)->json('data'), 'actor'), 'id')));
        $this->assertCount(2, $get('action=container.created')->json('data'));
        $this->assertCount(1, $get('action=plan')->json('data'));
        $this->assertCount(3, $get('from='.now()->subDays(7)->toDateString())->json('data'));
        $this->assertCount(1, $get('to='.now()->subDays(30)->toDateString())->json('data'));
        $get('')->assertJsonPath('data.0.workspace.id', $other->id)->assertJsonStructure(['meta' => ['total', 'current_page']]);
        $this->getJson('/api/v1/admin/audit?from=nope')->assertUnprocessable();
    }

    public function test_overview_and_audit_need_admin(): void
    {
        [$user] = $this->userWithWorkspace();
        $this->actingAs($user)->getJson('/api/v1/admin/overview')->assertForbidden();
        $this->actingAs($user)->getJson('/api/v1/admin/audit')->assertForbidden();
    }

    public function test_container_list_filters_over_limit(): void
    {
        [, $ws] = $this->userWithWorkspace();
        $ok = $this->makeContainer($ws);
        $over = $this->makeContainer($ws);
        $over->forceFill(['limit_state' => 'blocked'])->save();

        $ids = array_column($this->actingAs($this->platformAdmin())->getJson('/api/v1/admin/containers?limit=over')->assertOk()->json('data'), 'id');

        $this->assertSame([$over->id], $ids);
    }
}
