<?php

namespace Tests\Feature\Billing;

use App\Enums\WorkspaceRole;
use App\Models\BillingAccount;
use App\Models\Container;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Billing\BillingAccounts;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakePaddle;
use Tests\Support\PaddleWebhook;
use Tests\TestCase;

class InvoicingTest extends TestCase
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
        $this->ws->forceFill(['billing_country' => 'BD'])->save(); // Paddle needs a country to bill manual invoices
        PlanPrice::where('plan_id', Plan::where('code', 'pro')->value('id'))->where('interval', 'month')->update(['paddle_price_id' => 'pri_pro_m']);
        $this->paddle->on('GET /transactions/*', fn (Request $r) => str_ends_with($r->url(), '/invoice')
            ? ['data' => ['url' => 'https://sandbox-invoice.paddle.com/inv.pdf?token=abc']]
            : ['data' => ['id' => basename(parse_url($r->url(), PHP_URL_PATH)), 'details' => ['line_items' => [
                ['id' => 'txnitm_1', 'price_id' => 'pri_pro_m', 'quantity' => 1, 'product' => ['name' => 'Pro'], 'totals' => ['total' => '2000']],
            ]]]]);
        $this->paddle->on('POST /transactions', fn (Request $r) => ['data' => [
            'id' => 'txn_new', 'status' => 'billed', 'billed_at' => now()->toIso8601ZuluString(), 'invoice_number' => '2026-0001',
            'currency_code' => 'USD', 'customer_id' => $r['customer_id'], 'custom_data' => $r['custom_data'] ?? null,
            'details' => ['totals' => ['total' => '2000', 'tax' => '0', 'grand_total' => '2000']],
            'checkout' => ['url' => 'https://pay.example.test/checkout?_ptxn=txn_new'],
        ]]);
        $this->paddle->on('POST /adjustments', fn (Request $r) => ['data' => ['id' => 'adj_1', 'status' => 'pending_approval', 'transaction_id' => $r['transaction_id']]]);
    }

    private function transaction(Workspace $ws, string $id, ?BillingAccount $account = null): Transaction
    {
        return ($account ?? $this->account)->transactions()->create([
            'paddle_id' => $id, 'status' => 'completed', 'total' => '2000', 'tax' => '0', 'currency' => 'USD',
            'billed_at' => now(), 'invoice_number' => "INV-{$id}", 'workspace_id' => $ws->id,
        ]);
    }

    public function test_customer_sees_only_own_workspace_transactions(): void
    {
        [, $other] = $this->userWithWorkspace();
        $this->transaction($this->ws, 'txn_mine');
        // Same billing account, different workspace: not listed here.
        $this->transaction($other, 'txn_theirs');

        $rows = $this->actingAs($this->owner)->getJson("/api/v1/workspaces/{$this->ws->id}/transactions")->assertOk()->json('data');

        $this->assertSame(['txn_mine'], array_column($rows, 'paddle_id'));
        $this->assertSame(2000, $rows[0]['total_cents']);
    }

    public function test_transactions_need_a_billing_role(): void
    {
        $dev = User::factory()->create();
        $this->ws->addMember($dev, WorkspaceRole::Developer);

        $this->actingAs($dev)->getJson("/api/v1/workspaces/{$this->ws->id}/transactions")->assertForbidden();
    }

    public function test_invoice_pdf_redirects_after_authorization(): void
    {
        $t = $this->transaction($this->ws, 'txn_mine');

        $this->actingAs($this->owner)->get("/api/v1/transactions/{$t->id}/invoice")
            ->assertRedirect('https://sandbox-invoice.paddle.com/inv.pdf?token=abc');
    }

    public function test_other_workspace_invoice_is_403(): void
    {
        [, $other] = $this->userWithWorkspace();
        $t = $this->transaction($other, 'txn_theirs');

        $this->actingAs($this->owner)->get("/api/v1/transactions/{$t->id}/invoice")->assertForbidden();
        $this->assertCount(0, $this->paddle->sent('GET /transactions/*'));
    }

    public function test_billing_email_can_be_changed_by_billing_roles(): void
    {
        $this->actingAs($this->owner)->patchJson("/api/v1/workspaces/{$this->ws->id}/billing-email", ['email' => 'Finance@Acme.example'])
            ->assertOk()->assertJsonPath('email', 'finance@acme.example');
        $this->assertSame('finance@acme.example', $this->ws->fresh()->billingEmail());

        $viewer = User::factory()->create();
        $this->ws->addMember($viewer, WorkspaceRole::Viewer);
        $this->actingAs($viewer)->patchJson("/api/v1/workspaces/{$this->ws->id}/billing-email", ['email' => 'x@y.example'])->assertForbidden();
    }

    public function test_refund_full_calls_adjustment_and_fires_event(): void
    {
        $t = $this->transaction($this->ws, 'txn_1');
        $this->actingAs($this->platformAdmin());
        $channel = $this->postJson('/api/v1/admin/notifications/channels', ['type' => 'webhook', 'name' => 'ops', 'config' => ['url' => 'https://ops.example.test/hook']])->json('data.id');
        $this->putJson('/api/v1/admin/notifications/routes', ['routes' => ['refund.created' => [$channel]]])->assertOk();

        $this->postJson("/api/v1/admin/invoices/{$t->id}/refund", ['type' => 'full', 'reason' => 'Customer asked'])->assertOk()
            ->assertJsonPath('data.refund_status', 'pending_approval');

        $sent = $this->paddle->sent('POST /adjustments')[0];
        $this->assertSame('refund', $sent['action']);
        $this->assertSame('full', $sent['type']);
        $this->assertSame('txn_1', $sent['transaction_id']);
        $this->assertSame('Customer asked', $sent['reason']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.refund_requested']);
        $this->assertSame(['refund.created'], DB::table('notification_deliveries')->pluck('event')->all());
    }

    public function test_refund_partial_requires_items(): void
    {
        $t = $this->transaction($this->ws, 'txn_1');
        $this->actingAs($this->platformAdmin());

        $this->postJson("/api/v1/admin/invoices/{$t->id}/refund", ['type' => 'partial', 'reason' => 'Downtime'])->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->postJson("/api/v1/admin/invoices/{$t->id}/refund", ['type' => 'partial', 'reason' => 'Downtime', 'items' => [['item_id' => 'txnitm_1', 'amount_cents' => 500]]])->assertOk();
        $sent = $this->paddle->sent('POST /adjustments')[0];
        $this->assertSame([['item_id' => 'txnitm_1', 'type' => 'partial', 'amount' => '500']], $sent['items']);
    }

    public function test_refund_status_follows_adjustment_webhooks(): void
    {
        $t = $this->transaction($this->ws, 'txn_1');

        $this->paddleWebhook('adjustment.updated', ['id' => 'adj_1', 'action' => 'refund', 'status' => 'approved', 'transaction_id' => 'txn_1'])->assertOk();

        $this->assertSame('approved', $t->fresh()->refund_status);
    }

    public function test_manual_one_off_invoice_creates_manual_transaction(): void
    {
        $this->actingAs($this->platformAdmin());

        $res = $this->postJson('/api/v1/admin/invoices/manual', [
            'kind' => 'one_off', 'workspace_id' => $this->ws->id, 'billing_email' => 'ap@client.example', 'due_days' => 14,
            'items' => [['description' => 'Setup and migration', 'amount_cents' => 25000, 'quantity' => 1]],
        ])->assertCreated();

        $res->assertJsonPath('transaction_id', 'txn_new')->assertJsonPath('checkout_url', 'https://pay.example.test/checkout?_ptxn=txn_new');
        $sent = $this->paddle->sent('POST /transactions')[0];
        $this->assertSame('manual', $sent['collection_mode']);
        $this->assertSame('billed', $sent['status']);
        $this->assertTrue($sent['billing_details']['enable_checkout']);
        $this->assertSame(['interval' => 'day', 'frequency' => 14], $sent['billing_details']['payment_terms']);
        $this->assertSame('25000', $sent['items'][0]['price']['unit_price']['amount']);
        $this->assertSame('Setup and migration', $sent['items'][0]['price']['description']);
        $this->assertSame('standard', $sent['items'][0]['price']['product']['tax_category']);
        $this->assertSame($this->ws->id, $sent['custom_data']['workspace_id']);
        $this->assertCount(1, $this->paddle->sent('POST /customers'));

        $t = Transaction::where('paddle_id', 'txn_new')->sole();
        $this->assertSame($this->ws->id, $t->workspace_id);
        $this->assertSame('ap@client.example', $t->billable->email);
        $this->assertSame('ap@client.example', BillingAccount::find($t->billable_id)->email);
        $this->assertSame($this->account->id, $this->ws->fresh()->billing_account_id, 'the workspace keeps its own billing email');
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.created']);
    }

    public function test_a_manual_paddle_plan_invoice_is_monthly_or_yearly_only(): void
    {
        $this->actingAs($this->platformAdmin());

        $this->postJson('/api/v1/admin/invoices/manual', [
            'kind' => 'container_plan', 'workspace_id' => $this->ws->id, 'container_id' => $this->container->id,
            'plan' => 'pro', 'interval' => 'quarter', 'billing_email' => 'ap@client.example', 'due_days' => 30,
        ])->assertUnprocessable()->assertJsonValidationErrors('interval');
    }

    public function test_manual_container_plan_invoice_has_custom_data_and_subscription_type(): void
    {
        $this->actingAs($this->platformAdmin());

        $this->postJson('/api/v1/admin/invoices/manual', [
            'kind' => 'container_plan', 'workspace_id' => $this->ws->id, 'container_id' => $this->container->id,
            'plan' => 'pro', 'interval' => 'month', 'billing_email' => 'ap@client.example', 'due_days' => 30,
        ])->assertCreated();

        $sent = $this->paddle->sent('POST /transactions')[0];
        $this->assertSame([['price_id' => 'pri_pro_m', 'quantity' => 1]], $sent['items']);
        $this->assertSame('manual', $sent['collection_mode']);
        $this->assertSame([
            'workspace_id' => $this->ws->id, 'container_id' => $this->container->id,
            'plan_id' => Plan::where('code', 'pro')->value('id'), 'subscription_type' => "container:{$this->container->id}",
        ], $sent['custom_data']);
        $client = BillingAccount::where('email', 'ap@client.example')->sole();
        $this->assertSame($client->id, $this->container->fresh()->billing_account_id);
    }

    public function test_manual_container_plan_invoice_refused_for_foreign_or_subscribed_container(): void
    {
        $this->actingAs($this->platformAdmin());
        [, $other] = $this->userWithWorkspace();
        $foreign = $this->makeContainer($other);

        $this->postJson('/api/v1/admin/invoices/manual', [
            'kind' => 'container_plan', 'workspace_id' => $this->ws->id, 'container_id' => $foreign->id,
            'plan' => 'pro', 'interval' => 'month', 'billing_email' => 'ap@client.example', 'due_days' => 30,
        ])->assertUnprocessable()->assertJsonValidationErrors('container_id');
        $this->assertCount(0, $this->paddle->sent('POST /transactions'));
    }

    public function test_paid_manual_container_invoice_maps_plan_via_webhook(): void
    {
        $this->actingAs($this->platformAdmin());
        $this->postJson('/api/v1/admin/invoices/manual', [
            'kind' => 'container_plan', 'workspace_id' => $this->ws->id, 'container_id' => $this->container->id,
            'plan' => 'pro', 'interval' => 'month', 'billing_email' => 'ap@client.example', 'due_days' => 30,
        ])->assertCreated();
        $customerId = $this->paddle->sent('POST /transactions')[0]['customer_id'];
        $custom = $this->paddle->sent('POST /transactions')[0]['custom_data'];

        // Paddle turns the paid invoice into a manually-collected subscription for the client's customer.
        $this->paddleWebhook('subscription.created', $this->paddleSubscription('sub_inv', 'active', $customerId, 'pri_pro_m', $custom, ['collection_mode' => 'manual']))->assertOk();

        $this->assertSame('pro', $this->container->fresh()->plan->code);
    }

    public function test_completed_webhook_for_existing_manual_transaction_updates_and_links(): void
    {
        $this->actingAs($this->platformAdmin());
        $this->postJson('/api/v1/admin/invoices/manual', [
            'kind' => 'one_off', 'workspace_id' => $this->ws->id, 'billing_email' => 'ap@client.example', 'due_days' => 7,
            'items' => [['description' => 'Audit', 'amount_cents' => 2000, 'quantity' => 1]],
        ])->assertCreated();
        $customerId = $this->paddle->sent('POST /transactions')[0]['customer_id'];

        $this->paddleWebhook('transaction.completed', [
            'id' => 'txn_new', 'status' => 'completed', 'customer_id' => $customerId, 'subscription_id' => null,
            'invoice_number' => '2026-0001', 'currency_code' => 'USD', 'billed_at' => now()->toIso8601ZuluString(),
            'custom_data' => ['workspace_id' => $this->ws->id], 'details' => ['totals' => ['total' => '2000', 'tax' => '0']],
        ])->assertOk();

        $this->assertSame('completed', Transaction::where('paddle_id', 'txn_new')->value('status'));
    }

    public function test_card_transaction_is_linked_to_workspace_and_container(): void
    {
        $this->account->customer()->create(['paddle_id' => 'ctm_1', 'name' => 'Acme', 'email' => $this->account->email]);
        [, $victim] = $this->userWithWorkspace();

        $this->paddleWebhook('transaction.completed', [
            'id' => 'txn_card', 'status' => 'completed', 'customer_id' => 'ctm_1', 'subscription_id' => null,
            'invoice_number' => '1', 'currency_code' => 'USD', 'billed_at' => now()->toIso8601ZuluString(),
            'custom_data' => ['workspace_id' => $this->ws->id, 'container_id' => $this->container->id],
            'details' => ['totals' => ['total' => '2000', 'tax' => '0']],
        ])->assertOk();
        // custom_data naming another workspace is not trusted.
        $this->paddleWebhook('transaction.completed', [
            'id' => 'txn_forged', 'status' => 'completed', 'customer_id' => 'ctm_1', 'subscription_id' => null,
            'invoice_number' => '2', 'currency_code' => 'USD', 'billed_at' => now()->toIso8601ZuluString(),
            'custom_data' => ['workspace_id' => $victim->id], 'details' => ['totals' => ['total' => '2000', 'tax' => '0']],
        ])->assertOk();

        $card = Transaction::where('paddle_id', 'txn_card')->sole();
        $this->assertSame($this->ws->id, $card->workspace_id);
        $this->assertSame($this->container->id, $card->container_id);
        $this->assertNull(Transaction::where('paddle_id', 'txn_forged')->value('workspace_id'));
    }

    public function test_admin_invoice_list_filters(): void
    {
        $this->transaction($this->ws, 'txn_1');
        $this->account->transactions()->create(['paddle_id' => 'txn_2', 'status' => 'past_due', 'total' => '500', 'tax' => '0', 'currency' => 'USD', 'billed_at' => now()->subMonths(2), 'workspace_id' => $this->ws->id]);
        $this->actingAs($this->platformAdmin());

        $this->assertCount(2, $this->getJson('/api/v1/admin/invoices')->assertOk()->json('data'));
        $this->assertSame(['txn_2'], array_column($this->getJson('/api/v1/admin/invoices?status=past_due')->json('data'), 'paddle_id'));
        $this->assertSame(['txn_1'], array_column($this->getJson('/api/v1/admin/invoices?from='.now()->subWeek()->toDateString())->json('data'), 'paddle_id'));
        $this->assertSame(['txn_1'], array_column($this->getJson('/api/v1/admin/invoices?q=INV-txn_1')->json('data'), 'paddle_id'));
        $this->assertCount(2, $this->getJson("/api/v1/admin/invoices?workspace={$this->ws->id}")->json('data'));
        $this->get('/api/v1/admin/invoices/'.Transaction::where('paddle_id', 'txn_1')->value('id').'/pdf')->assertRedirect('https://sandbox-invoice.paddle.com/inv.pdf?token=abc');
        $this->getJson('/api/v1/admin/invoices/'.Transaction::where('paddle_id', 'txn_1')->value('id'))->assertOk()->assertJsonPath('data.items.0.id', 'txnitm_1');
    }

    public function test_billing_email_of_another_customer_cannot_be_adopted(): void
    {
        [$otherOwner, $other] = $this->userWithWorkspace();
        $theirs = app(BillingAccounts::class)->setBillingEmail($other, 'ap@other-customer.example');

        $this->actingAs($this->owner)->patchJson("/api/v1/workspaces/{$this->ws->id}/billing-email", ['email' => 'AP@other-customer.example'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertNotSame($theirs->id, $this->ws->fresh()->billing_account_id);
    }

    public function test_billing_email_of_a_member_can_be_shared(): void
    {
        [$otherOwner, $other] = $this->userWithWorkspace();
        $shared = app(BillingAccounts::class)->forWorkspace($other); // the other owner's own email

        // The same person owns this workspace too: their account may be reused.
        $this->ws->addMember($otherOwner, WorkspaceRole::Billing);
        $this->actingAs($this->owner)->patchJson("/api/v1/workspaces/{$this->ws->id}/billing-email", ['email' => $otherOwner->email])->assertOk();

        $this->assertSame($shared->id, $this->ws->fresh()->billing_account_id);
    }

    public function test_manual_invoice_sends_a_billing_address(): void
    {
        $this->paddle->on('POST /customers/*/addresses', fn (Request $r) => ['data' => ['id' => 'add_1', 'country_code' => $r['country_code']]]);
        $this->actingAs($this->platformAdmin());

        $this->postJson('/api/v1/admin/invoices/manual', [
            'kind' => 'one_off', 'workspace_id' => $this->ws->id, 'billing_email' => 'ap@client.example', 'due_days' => 14,
            'items' => [['description' => 'Setup', 'amount_cents' => 25000, 'quantity' => 1]],
        ])->assertCreated();

        $this->assertSame('BD', $this->paddle->sent('POST /customers/*/addresses')[0]['country_code']);
        $this->assertSame('add_1', $this->paddle->sent('POST /transactions')[0]['address_id']);
    }

    public function test_manual_invoice_needs_a_country(): void
    {
        $this->ws->forceFill(['billing_country' => null])->save();
        $this->actingAs($this->platformAdmin());

        $this->postJson('/api/v1/admin/invoices/manual', [
            'kind' => 'one_off', 'workspace_id' => $this->ws->id, 'billing_email' => 'ap@client.example', 'due_days' => 14,
            'items' => [['description' => 'Setup', 'amount_cents' => 25000, 'quantity' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors('country_code');

        $this->postJson('/api/v1/admin/invoices/manual', [
            'kind' => 'one_off', 'workspace_id' => $this->ws->id, 'billing_email' => 'ap@client.example', 'due_days' => 14, 'country_code' => 'us',
            'items' => [['description' => 'Setup', 'amount_cents' => 25000, 'quantity' => 1]],
        ])->assertCreated();
        $this->assertSame('US', $this->paddle->sent('POST /customers/*/addresses')[0]['country_code']);
    }
}
