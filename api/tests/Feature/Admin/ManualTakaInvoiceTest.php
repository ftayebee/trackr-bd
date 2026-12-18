<?php

namespace Tests\Feature\Admin;

use App\Models\GatewayInvoice;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Notifications\InvoiceIssued;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Admin → Invoices → New invoice while Paddle isn't connected: the invoice goes out as a taka invoice. */
class ManualTakaInvoiceTest extends TestCase
{
    private function body(array $extra = []): array
    {
        Settings::put('payments.paddle.enabled', false);
        [$owner, $ws] = $this->userWithWorkspace();
        $container = $this->makeContainer($ws);

        return [
            'kind' => 'container_plan', 'workspace_id' => $ws->id, 'billing_email' => $owner->email, 'due_days' => 30,
            'country_code' => 'BD', 'container_id' => $container->id, 'plan' => 'pro', 'interval' => 'month', ...$extra,
        ];
    }

    private function takaOn(): void
    {
        config(['payments.gateways.sslcommerz' => ['sandbox' => true, 'store_id' => 'st', 'store_password' => 'pw']]);
        Settings::put('payments.sslcommerz.enabled', true);
        Plan::where('code', 'pro')->update(['price_bdt_month' => 99900]);
    }

    public function test_plan_invoice_is_issued_in_taka_when_paddle_is_off(): void
    {
        Notification::fake();
        $this->takaOn();
        $body = $this->body();

        $res = $this->actingAs($this->platformAdmin())->postJson('/api/v1/admin/invoices/manual', $body)->assertCreated();

        $invoice = GatewayInvoice::sole();
        $res->assertJsonPath('invoice.number', $invoice->number);
        $this->assertSame(['open', 'BDT', 99900, $body['container_id']], [$invoice->status, $invoice->currency, $invoice->amount_minor, $invoice->container_id]);
        $this->assertTrue($invoice->due_at->isSameDay(now()->addDays(30)));
        $this->assertSame('pending', GatewaySubscription::sole()->status);
        Notification::assertSentTimes(InvoiceIssued::class, 1);
    }

    public function test_unpaid_admin_invoice_survives_the_stale_checkout_cleanup_until_due(): void
    {
        Notification::fake();
        $this->takaOn();
        $this->actingAs($this->platformAdmin())->postJson('/api/v1/admin/invoices/manual', $this->body())->assertCreated();

        $this->travel(3)->days();
        $this->artisan('payments:renew');
        $this->assertSame('pending', GatewaySubscription::sole()->status);
        $this->assertSame('open', GatewayInvoice::sole()->status);

        $this->travel(30)->days();
        $this->artisan('payments:renew');
        $this->assertSame('canceled', GatewaySubscription::sole()->status);
    }

    public function test_clear_message_when_no_way_to_bill(): void
    {
        $this->actingAs($this->platformAdmin())->postJson('/api/v1/admin/invoices/manual', $this->body())
            ->assertStatus(422)->assertJsonValidationErrors('plan');
        $this->postJson('/api/v1/admin/invoices/manual', $this->body(['kind' => 'one_off', 'items' => [['description' => 'Setup', 'amount_cents' => 5000]]]))
            ->assertStatus(422)->assertJsonValidationErrors('kind');
    }
}
