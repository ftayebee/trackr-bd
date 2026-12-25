<?php

namespace Tests\Feature\Billing;

use App\Enums\WorkspaceRole;
use App\Models\Container;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\MovedToFree;
use App\Notifications\PlanEndingSoon;
use App\Services\Billing\BillingAccounts;
use App\Services\Billing\SubscriptionMapper;
use App\Services\Payments\LocalBilling;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PlanNoticesTest extends TestCase
{
    private User $owner;

    private User $billing;

    private User $member;

    private Workspace $ws;

    private Container $container;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        [$this->owner, $this->ws] = $this->userWithWorkspace();
        $this->billing = User::factory()->create();
        $this->member = User::factory()->create();
        $this->ws->addMember($this->billing, WorkspaceRole::Billing);
        $this->ws->addMember($this->member, WorkspaceRole::Developer);
        $this->container = $this->makeContainer($this->ws, 'eu', 'pro');
    }

    private function comp(?\DateTimeInterface $until): void
    {
        $this->container->workspace->forceFill(['comped_plan_id' => Plan::where('code', 'pro')->value('id'), 'comped_until' => $until])->save();
    }

    private function localSub(array $attrs = []): GatewaySubscription
    {
        return GatewaySubscription::create($attrs + [
            'container_id' => $this->container->id, 'workspace_id' => $this->ws->id, 'plan_id' => Plan::where('code', 'pro')->value('id'),
            'interval' => 'month', 'gateway' => 'bkash', 'currency' => 'BDT', 'amount_minor' => 250000, 'status' => 'active',
            'current_period_start' => now()->subMonth(), 'current_period_end' => now()->addDays(20),
        ]);
    }

    private function paddleSub(string $status = 'active', array $attrs = []): Subscription
    {
        $account = app(BillingAccounts::class)->forWorkspace($this->ws);
        $this->container->workspace->forceFill(['billing_account_id' => $account->id])->save();

        return $account->subscriptions()->create($attrs + ['type' => $this->container->workspace->subscriptionType(), 'paddle_id' => 'sub_1', 'status' => $status]);
    }

    private function notifyEnding(): void
    {
        $this->artisan('plans:notify-ending')->assertSuccessful();
    }

    public function test_comp_ending_within_three_days_notifies_billing_contacts_once(): void
    {
        $this->comp(now()->addDays(2));

        $this->notifyEnding();
        $this->notifyEnding();

        Notification::assertSentToTimes($this->owner, PlanEndingSoon::class, 1);
        Notification::assertSentToTimes($this->billing, PlanEndingSoon::class, 1);
        Notification::assertNotSentTo($this->member, PlanEndingSoon::class);
        Notification::assertSentTo($this->owner, PlanEndingSoon::class, fn (PlanEndingSoon $n) => $n->source === 'comp');
    }

    public function test_comp_end_date_changed_notifies_again(): void
    {
        $this->comp(now()->addDays(2));
        $this->notifyEnding();

        $this->comp(now()->addDays(3)->subHour());
        $this->notifyEnding();

        Notification::assertSentToTimes($this->owner, PlanEndingSoon::class, 2);
    }

    public function test_comp_ending_later_than_three_days_is_ignored(): void
    {
        $this->comp(now()->addDays(5));

        $this->notifyEnding();

        Notification::assertNothingSent();
    }

    public function test_local_subscription_cancelling_at_period_end_notifies(): void
    {
        $this->localSub(['cancel_at_period_end' => true, 'current_period_end' => now()->addDay()]);

        $this->notifyEnding();

        Notification::assertSentTo($this->owner, PlanEndingSoon::class, fn (PlanEndingSoon $n) => $n->source === 'cancelled');
    }

    public function test_local_subscription_renewing_is_ignored(): void
    {
        $this->localSub(['cancel_at_period_end' => false, 'current_period_end' => now()->addDay()]);

        $this->notifyEnding();

        Notification::assertNothingSent();
    }

    public function test_paddle_subscription_cancelling_notifies(): void
    {
        $this->paddleSub('active', ['ends_at' => now()->addDays(2)]);

        $this->notifyEnding();

        Notification::assertSentTo($this->owner, PlanEndingSoon::class, fn (PlanEndingSoon $n) => $n->source === 'cancelled');
    }

    public function test_comped_and_cancelling_container_gets_one_notice(): void
    {
        $this->comp(now()->addDays(2));
        $this->localSub(['cancel_at_period_end' => true, 'current_period_end' => now()->addDay()]);

        $this->notifyEnding();

        Notification::assertSentToTimes($this->owner, PlanEndingSoon::class, 1);
    }

    public function test_expired_comp_sends_moved_to_free(): void
    {
        $this->comp(now()->subMinute());

        $this->artisan('billing:expire-comps')->assertSuccessful();

        Notification::assertSentTo($this->owner, MovedToFree::class, fn (MovedToFree $n) => $n->reason === 'comp_expired');
        Notification::assertSentTo($this->billing, MovedToFree::class);
        Notification::assertNotSentTo($this->member, MovedToFree::class);
    }

    public function test_unpaid_local_subscription_end_sends_moved_to_free(): void
    {
        $sub = $this->localSub(['status' => 'past_due']);

        app(LocalBilling::class)->end($sub, 'ended', 'unpaid after grace');

        Notification::assertSentTo($this->owner, MovedToFree::class, fn (MovedToFree $n) => $n->reason === 'unpaid');
    }

    public function test_cancelled_local_subscription_end_sends_moved_to_free(): void
    {
        $sub = $this->localSub();

        app(LocalBilling::class)->end($sub, 'canceled', 'canceled at period end');

        Notification::assertSentTo($this->owner, MovedToFree::class, fn (MovedToFree $n) => $n->reason === 'subscription_ended');
    }

    public function test_a_deleted_account_gets_no_moved_to_free(): void
    {
        $sub = $this->localSub();
        $this->container->workspace->delete();

        app(LocalBilling::class)->end($sub, 'canceled', 'account deleted');

        Notification::assertNotSentTo($this->owner, MovedToFree::class);
    }

    public function test_paddle_end_sends_moved_to_free_once(): void
    {
        $sub = $this->paddleSub('canceled');

        app(SubscriptionMapper::class)->map($this->container->workspace->fresh(), $sub);
        app(SubscriptionMapper::class)->map($this->container->workspace->fresh(), $sub);

        Notification::assertSentToTimes($this->owner, MovedToFree::class, 1);
        Notification::assertSentTo($this->owner, MovedToFree::class, fn (MovedToFree $n) => $n->reason === 'subscription_ended');
    }

    public function test_paddle_paused_after_failed_payments_is_unpaid(): void
    {
        $sub = $this->paddleSub('paused');

        app(SubscriptionMapper::class)->map($this->container->workspace->fresh(), $sub);

        Notification::assertSentTo($this->owner, MovedToFree::class, fn (MovedToFree $n) => $n->reason === 'unpaid');
    }

    public function test_moving_to_free_clears_the_ending_notice(): void
    {
        $this->comp(now()->addDays(2));
        $this->notifyEnding();
        $this->assertNotNull($this->container->workspace->fresh()->plan_ending_notified_for);

        $this->comp(now()->subMinute());
        $this->artisan('billing:expire-comps')->assertSuccessful();

        $this->assertNull($this->container->workspace->fresh()->plan_ending_notified_for);
    }
}
