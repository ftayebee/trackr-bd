<?php

namespace Tests\Feature\FollowUps;

use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRunner;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Rules\LimitReached;
use App\Services\FollowUps\Rules\PaymentDue;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Support\SpySms;
use Tests\TestCase;

class BillingRulesTest extends TestCase
{
    private User $owner;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        // Noon in Dhaka: SMS that can wait are held back at night.
        $this->travelTo(Carbon::parse('2027-03-15 06:00:00', 'UTC'));
        [$this->owner, $this->workspace] = $this->userWithWorkspace();
        $this->owner->forceFill([
            'locale' => 'en', 'phone' => '+8801712345678', 'phone_verified_at' => now(), 'sms_opt_in_at' => now(),
        ])->save();
        $this->workspace->forceFill(['name' => 'Shop'])->save();
    }

    /** @return list<Due> */
    private function due(string $rule): array
    {
        return [...app($rule)->due(now())];
    }

    private function takaSubscription(string $status, \DateTimeInterface $periodEnd, string $gateway = 'bkash'): GatewaySubscription
    {
        return GatewaySubscription::create([
            'container_id' => $this->makeContainer($this->workspace)->id, 'workspace_id' => $this->workspace->id,
            'plan_id' => Plan::where('code', 'pro')->value('id'), 'interval' => 'month', 'gateway' => $gateway,
            'currency' => 'BDT', 'amount_minor' => 250000, 'status' => $status,
            'current_period_start' => now()->subMonth(), 'current_period_end' => $periodEnd,
        ]);
    }

    private function block(?\DateTimeInterface $at, ?\DateTimeInterface $periodStart = null): void
    {
        $this->workspace->forceFill([
            'limit_state' => 'blocked', 'blocked_at' => $at, 'period_started_at' => $periodStart ?? now()->startOfMonth(),
        ])->save();
    }

    public function test_the_billing_rules_are_registered(): void
    {
        $this->assertContains(PaymentDue::class, FollowUpRunner::RULES);
        $this->assertContains(LimitReached::class, FollowUpRunner::RULES);
    }

    public function test_a_past_due_taka_subscription_sends_one_sms_and_no_email(): void
    {
        Settings::set(['followups.enabled' => true, 'followups.test_mode' => false], $this->platformAdmin());
        $end = now()->subHours(3);
        $subscription = $this->takaSubscription('past_due', $end);

        [$due] = $this->due(PaymentDue::class);
        $this->assertTrue($due->user->is($this->owner));
        $this->assertSame(['payment_due', "sub:{$subscription->id}:{$end->timestamp}", ['sms']], [$due->key, $due->scope, $due->channels]);
        $this->assertSame(['workspace' => 'Shop', 'url' => Links::app('/billing')], $due->params);

        $sms = new SpySms;
        $runner = new FollowUpRunner($sms, [app(PaymentDue::class)]);
        $runner->run();
        $runner->run();

        $this->assertCount(1, $sms->sent);
        $this->assertSame('Trackr BD: the payment for Shop is overdue. Pay now to keep your plan: '.Links::site().'/billing', $sms->sent[0]['message']);
        Notification::assertNothingSent();
    }

    public function test_a_paid_or_long_overdue_subscription_sends_nothing(): void
    {
        $this->takaSubscription('active', now()->addDays(20));
        $this->takaSubscription('past_due', now()->subDays(5));
        $this->takaSubscription('ended', now()->subHours(3));

        $this->assertSame([], $this->due(PaymentDue::class));
    }

    public function test_a_card_subscription_is_left_to_its_own_gateway(): void
    {
        $this->takaSubscription('past_due', now()->subHours(3), 'stripe');

        $this->assertSame([], $this->due(PaymentDue::class));
    }

    public function test_a_suspended_workspace_gets_no_payment_sms(): void
    {
        $this->takaSubscription('past_due', now()->subHours(3));
        $this->workspace->forceFill(['suspended_at' => now()])->save();

        $this->assertSame([], $this->due(PaymentDue::class));
    }

    public function test_a_blocked_workspace_sends_one_sms_per_period(): void
    {
        $start = now()->startOfMonth();
        $this->block(now()->subHour(), $start);

        [$due] = $this->due(LimitReached::class);
        $this->assertTrue($due->user->is($this->owner));
        $this->assertSame(['limit_reached', "workspace:{$this->workspace->id}:{$start->timestamp}", ['sms']], [$due->key, $due->scope, $due->channels]);
        $this->assertSame(['workspace' => 'Shop', 'url' => Links::app('/billing')], $due->params);

        // Blocked again in the next period.
        $next = $start->copy()->addMonth();
        $this->travelTo($next->copy()->addDays(10));
        $this->block(now()->subHour(), $next);

        $this->assertNotSame($due->scope, $this->due(LimitReached::class)[0]->scope);
    }

    public function test_a_workspace_that_is_not_blocked_or_was_blocked_long_ago_sends_nothing(): void
    {
        $this->block(now()->subDays(4));
        $this->assertSame([], $this->due(LimitReached::class));

        // Blocked before the block time was recorded.
        $this->block(null);
        $this->assertSame([], $this->due(LimitReached::class));

        $this->workspace->forceFill(['limit_state' => 'grace', 'blocked_at' => now()->subHour()])->save();
        $this->assertSame([], $this->due(LimitReached::class));
    }
}
