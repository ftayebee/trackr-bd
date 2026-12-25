<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Support\PlatformEvents;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Applies a Cashier subscription's state to the account (workspace) it bills. Webhook custom_data can be
 * set by anyone opening a checkout, so the subscription type must name the claimed workspace and the
 * payer must be the workspace's billing account; otherwise nothing changes.
 */
class SubscriptionMapper
{
    public const LIVE = ['active', 'trialing', 'past_due', 'paused'];

    /** Type prefix for subscriptions that could not be verified against an account. */
    public const UNVERIFIED = 'unverified:';

    /** Called with the workspace after its plan changed (limits are re-checked). */
    public static array $planChanged = [];

    public function apply(Subscription $sub, array $customData, CarbonInterface $occurredAt): void
    {
        if ($sub->last_event_at && $sub->last_event_at->gt($occurredAt)) {
            return;
        }
        $sub->forceFill(['last_event_at' => $occurredAt])->save();

        $workspace = $this->resolve($sub, $customData);
        if ($workspace) {
            $this->map($workspace, $sub);
        } elseif (! str_starts_with((string) $sub->type, self::UNVERIFIED)) {
            // Cashier stored the type from custom_data, which the payer controls. Retype the row so
            // lookups by account type (billing page, checkout, cancel, suspension, MRR) skip it.
            $sub->forceFill(['type' => self::UNVERIFIED.$sub->paddle_id])->save();
        }
    }

    /** Apply the subscription's current state to an account already known to be its own. */
    public function map(Workspace $workspace, Subscription $sub): void
    {
        match (true) {
            in_array($sub->status, ['active', 'trialing'], true) => $this->activate($workspace, $sub),
            $sub->status === 'past_due' => $this->pastDue($workspace, $sub),
            $sub->status === 'canceled', $sub->status === 'paused' && ! $sub->paused_by_suspension => $this->end($workspace, $sub),
            default => null,
        };
    }

    private function resolve(Subscription $sub, array $customData): ?Workspace
    {
        $workspace = Workspace::find($customData['workspace_id'] ?? null);
        $reason = match (true) {
            ! $workspace => 'workspace not found or deleted',
            $sub->type !== $workspace->subscriptionType() => 'subscription type does not match the workspace',
            $sub->billable_type !== (new BillingAccount)->getMorphClass() => 'unexpected billable',
            (int) $sub->billable_id !== (int) $workspace->billing_account_id => 'payer is not this workspace\'s billing account',
            default => null,
        };
        if ($reason) {
            Log::warning('Paddle subscription ignored: '.$reason, ['subscription' => $sub->paddle_id, 'custom_data' => $customData]);

            return null;
        }

        return $workspace;
    }

    private function activate(Workspace $workspace, Subscription $sub): void
    {
        $plan = Plan::forPaddlePrice($sub->items()->value('price_id'));
        if (! $plan) {
            Log::warning('Paddle subscription has an unknown price', ['subscription' => $sub->paddle_id]);

            return;
        }
        // A paid subscription replaces any comp.
        $this->setPlan($workspace, $plan, [
            'billing_account_id' => $sub->billable_id, 'billing_state' => null, 'comped_plan_id' => null, 'comped_until' => null,
        ]);
        // Every Paddle event re-applies an active subscription: tell the admins once, the first time.
        if (Cache::add("platform-event:subscription.created:paddle:{$sub->paddle_id}", true, now()->addDays(400))) {
            PlatformEvents::fire('subscription.created', $this->summary($workspace, $sub, "{$plan->name} (paddle)"));
        }
    }

    private function pastDue(Workspace $workspace, Subscription $sub): void
    {
        if ($workspace->billing_state !== 'past_due') {
            $workspace->forceFill(['billing_state' => 'past_due'])->save();
            PlatformEvents::fire('subscription.past_due', $this->summary($workspace, $sub, 'payment is past due'));
        }
    }

    private function end(Workspace $workspace, Subscription $sub): void
    {
        // A late event for an older subscription must not end the one the account now has.
        $newer = Subscription::where('type', $sub->type)->where('id', '!=', $sub->id)->whereIn('status', ['active', 'trialing', 'past_due'])->exists();
        if ($newer) {
            return;
        }
        // Idempotent: billing:sync re-applies ended subscriptions. A comp granted after the end
        // stands on its own, and an account already back on the default plan needs nothing.
        $default = Plan::default();
        if ($workspace->comped_plan_id || ($workspace->plan_id === $default->id && $workspace->billing_state === null)) {
            return;
        }
        $this->setPlan($workspace, $default, ['billing_state' => null]);
        PlatformEvents::fire('subscription.canceled', $this->summary($workspace, $sub, $sub->status === 'paused' ? 'paused after failed payments' : 'canceled'));
        app(PlanNotices::class)->movedToFree($workspace, $sub->status === 'paused' ? 'unpaid' : 'subscription_ended');
    }

    private function setPlan(Workspace $workspace, Plan $plan, array $extra): void
    {
        app(WorkspacePlans::class)->assign($workspace, $plan, $extra);
    }

    private function summary(Workspace $workspace, Subscription $sub, string $what): array
    {
        return [
            'workspace' => $workspace->name,
            'subscription' => $sub->paddle_id,
            'summary' => "{$workspace->name}: {$what}",
        ];
    }
}
