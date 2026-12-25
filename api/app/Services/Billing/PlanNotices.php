<?php

namespace App\Services\Billing;

use App\Models\Workspace;
use App\Notifications\MovedToFree;
use App\Notifications\PlanEndingSoon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Notification;

/** Tells a workspace's billing contacts that the account's paid plan is about to end, or has. */
class PlanNotices
{
    /** @param  'comp'|'cancelled'  $source */
    public function endingSoon(Workspace $workspace, CarbonInterface $endsAt, string $source): bool
    {
        if ($workspace->plan_ending_notified_for?->equalTo($endsAt)) {
            return false;
        }
        $workspace->loadMissing('plan', 'compedPlan');
        $plan = $source === 'comp' ? ($workspace->compedPlan ?? $workspace->plan) : $workspace->plan;

        Notification::send($workspace->billingContacts(), new PlanEndingSoon($workspace, $plan, $endsAt, $source));
        $workspace->forceFill(['plan_ending_notified_for' => $endsAt])->saveQuietly();

        return true;
    }

    /** @param  'comp_expired'|'unpaid'|'subscription_ended'  $reason */
    public function movedToFree(?Workspace $workspace, string $reason): void
    {
        if (! $workspace || $workspace->trashed()) {
            return;
        }
        Notification::send($workspace->billingContacts(), new MovedToFree($workspace, $reason));
        $workspace->forceFill(['plan_ending_notified_for' => null])->saveQuietly();
    }
}
