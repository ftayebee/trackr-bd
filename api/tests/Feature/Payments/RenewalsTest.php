<?php

namespace Tests\Feature\Payments;

use App\Models\Container;
use App\Models\GatewayInvoice;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Notifications\InvoiceIssued;
use App\Notifications\InvoiceOverdue;
use App\Services\Billing\SubscriptionMapper;
use App\Services\Payments\LocalBilling;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RenewalsTest extends TestCase
{
    private Container $container;

    private GatewaySubscription $sub;

    private Carbon $end;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        Plan::where('code', 'pro')->update(['price_bdt_month' => 250000]);
        Plan::where('code', 'business')->update(['price_bdt_month' => 500000]);
        [, $ws] = $this->userWithWorkspace();
        $this->container = $this->makeContainer($ws, 'eu', 'pro');
        $pro = Plan::where('code', 'pro')->first();
        $start = now()->subDays(20)->startOfMinute();
        $this->end = $start->copy()->addMonth();
        $this->sub = GatewaySubscription::create([
            'container_id' => $this->container->id, 'workspace_id' => $ws->id, 'plan_id' => $pro->id, 'interval' => 'month',
            'gateway' => 'bkash', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'active',
            'current_period_start' => $start, 'current_period_end' => $this->end,
        ]);
        GatewayInvoice::create([
            'gateway_subscription_id' => $this->sub->id, 'workspace_id' => $ws->id, 'container_id' => $this->container->id,
            'plan_id' => $pro->id, 'interval' => 'month', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'paid',
            'period_start' => $start, 'period_end' => $this->end, 'due_at' => $start, 'paid_at' => $start, 'paid_gateway' => 'bkash',
        ]);
    }

    private function renew(): void
    {
        $this->artisan('payments:renew')->assertSuccessful();
    }

    private function openInvoices()
    {
        return GatewayInvoice::where('status', 'open')->get();
    }

    private function pay(GatewayInvoice $invoice): void
    {
        $invoice->forceFill(['status' => 'paid', 'paid_at' => now(), 'paid_gateway' => 'bkash', 'reference' => 'X'])->save();
        app(LocalBilling::class)->applyPaidInvoice($invoice);
    }

    public function test_issues_invoice_seven_days_before_end_once(): void
    {
        $this->travelTo($this->end->copy()->subDays(8));
        $this->renew();
        $this->assertCount(0, $this->openInvoices());

        $this->travelTo($this->end->copy()->subDays(7)->addMinute());
        $this->renew();
        $this->renew();

        $invoice = $this->openInvoices()->sole();
        $this->assertTrue($invoice->period_start->eq($this->end));
        $this->assertTrue($invoice->period_end->eq($this->end->copy()->addMonth()));
        $this->assertTrue($invoice->due_at->eq($this->end));
        $this->assertSame(250000, $invoice->amount_minor);
        Notification::assertSentTimes(InvoiceIssued::class, 1);
    }

    public function test_scheduled_change_applies_to_next_invoice(): void
    {
        $business = Plan::where('code', 'business')->first();
        app(LocalBilling::class)->scheduleChange($this->sub, $business, 'month');

        $this->travelTo($this->end->copy()->subDays(6));
        $this->renew();
        $invoice = $this->openInvoices()->sole();
        $this->assertSame($business->id, $invoice->plan_id);
        $this->assertSame(500000, $invoice->amount_minor);
        $this->assertNull($this->sub->refresh()->scheduled_plan_id);

        $this->pay($invoice);
        $this->assertSame('pro', $this->container->refresh()->plan->code, 'the change waits for the renewal');

        $this->travelTo($this->end->copy()->addMinute());
        $this->renew();
        $this->assertSame('business', $this->container->refresh()->plan->code);
        $this->assertSame('active', $this->sub->refresh()->status);
    }

    public function test_unpaid_at_end_goes_past_due_then_free_after_grace(): void
    {
        $this->travelTo($this->end->copy()->subDays(3));
        $this->renew();
        $this->travelTo($this->end->copy()->addDay());
        $this->renew();

        $this->sub->refresh();
        $this->assertSame('past_due', $this->sub->status);
        $this->assertTrue($this->sub->grace_ends_at->eq($this->end->copy()->addDays(7)));
        $this->assertSame('past_due', $this->container->workspace->refresh()->billing_state);
        $this->assertSame('pro', $this->container->plan->code);
        Notification::assertSentTimes(InvoiceOverdue::class, 1);

        $this->travelTo($this->end->copy()->addDays(8));
        $this->renew();

        $this->assertSame('ended', $this->sub->refresh()->status);
        $this->assertSame('free', $this->container->refresh()->plan->code);
        $this->assertNull($this->container->workspace->billing_state);
        $this->assertCount(0, $this->openInvoices());
        $this->assertSame(1, GatewayInvoice::where('status', 'void')->count());
    }

    public function test_paying_in_grace_continues_from_old_end(): void
    {
        $this->travelTo($this->end->copy()->subDays(3));
        $this->renew();
        $this->travelTo($this->end->copy()->addDays(3));
        $this->renew();

        $this->pay($this->openInvoices()->sole());

        $this->sub->refresh();
        $this->assertSame('active', $this->sub->status);
        $this->assertTrue($this->sub->current_period_end->eq($this->end->copy()->addMonth()));
        $this->assertNull($this->sub->grace_ends_at);
        $this->assertNull($this->container->workspace->refresh()->billing_state);
    }

    public function test_cancel_at_period_end_ends_without_invoice(): void
    {
        app(LocalBilling::class)->cancelAtPeriodEnd($this->sub, true);

        $this->travelTo($this->end->copy()->subDays(5));
        $this->renew();
        $this->assertCount(0, $this->openInvoices());

        $this->travelTo($this->end->copy()->addMinute());
        $this->renew();
        $this->assertSame('canceled', $this->sub->refresh()->status);
        $this->assertSame('free', $this->container->refresh()->plan->code);
    }

    public function test_stale_pending_is_cleaned_up(): void
    {
        $pending = GatewaySubscription::create([
            'container_id' => $this->container->id, 'workspace_id' => $this->container->workspace_id, 'plan_id' => $this->sub->plan_id,
            'interval' => 'month', 'gateway' => 'eps', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'pending',
        ]);
        $invoice = GatewayInvoice::create([
            'gateway_subscription_id' => $pending->id, 'workspace_id' => $pending->workspace_id, 'container_id' => $this->container->id,
            'plan_id' => $pending->plan_id, 'interval' => 'month', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'open',
            'period_start' => now(), 'period_end' => now()->addMonth(), 'due_at' => now(),
        ]);

        $changes = 0;
        SubscriptionMapper::$planChanged = [function () use (&$changes) {
            $changes++;
        }];
        $this->travel(25)->hours();
        $this->renew();
        SubscriptionMapper::$planChanged = [];

        $this->assertSame('canceled', $pending->refresh()->status);
        $this->assertSame('void', $invoice->refresh()->status);
        $this->assertSame('active', $this->sub->refresh()->status);
        $this->assertSame('pro', $this->container->refresh()->plan->code);
        $this->assertSame(0, $changes, 'an abandoned checkout never changes the plan');
    }

    public function test_resumed_past_due_subscription_gets_an_invoice(): void
    {
        $this->travelTo($this->end->copy()->addHour());
        $this->renew();
        $billing = app(LocalBilling::class);
        $billing->cancelAtPeriodEnd($this->sub->refresh(), true);
        $this->assertCount(0, $this->openInvoices());

        $billing->cancelAtPeriodEnd($this->sub->refresh(), false);
        $this->renew();

        $this->assertSame('past_due', $this->sub->refresh()->status);
        $this->assertCount(1, $this->openInvoices());
        $this->assertTrue($this->openInvoices()->first()->period_start->eq($this->end));
    }

    public function test_past_due_without_any_renewal_invoice_gets_one(): void
    {
        // Canceled near the end (no invoice issued), then resumed after the period ended.
        $this->sub->update(['cancel_at_period_end' => true]);
        $this->travelTo($this->end->copy()->subHour());
        $this->renew();
        $this->sub->update(['cancel_at_period_end' => false]);
        $this->travelTo($this->end->copy()->addHour());

        $this->renew();

        $this->assertSame('past_due', $this->sub->refresh()->status);
        $this->assertCount(1, $this->openInvoices());
    }

    public function test_a_stale_copy_does_not_undo_a_payment(): void
    {
        $this->travelTo($this->end->copy()->subDays(3));
        $this->renew();
        $invoice = $this->openInvoices()->sole();
        $this->travelTo($this->end->copy()->addMinute());
        $stale = GatewaySubscription::find($this->sub->id);

        $this->pay($invoice);
        app(LocalBilling::class)->markPastDue($stale);

        $this->assertSame('active', $this->sub->refresh()->status);
        $this->assertNull($this->container->workspace->refresh()->billing_state);
    }

    public function test_one_broken_row_does_not_stop_the_run(): void
    {
        [, $other] = $this->userWithWorkspace();
        $broken = $this->makeContainer($other, 'eu', 'pro');
        $pro = Plan::where('code', 'pro')->first();
        GatewaySubscription::create([
            'container_id' => $broken->id, 'workspace_id' => $other->id, 'plan_id' => $pro->id, 'interval' => 'month',
            'gateway' => 'bkash', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'active',
            'current_period_start' => now()->subDays(40), 'current_period_end' => now()->subDays(10),
        ]);
        $other->delete();
        $this->travelTo($this->end->copy()->addHour());

        $this->renew();

        $this->assertSame('past_due', $this->sub->refresh()->status);
    }
}
