<?php

namespace App\Services\Billing;

use App\Models\Container;
use App\Notifications\MovedToFree;
use App\Notifications\PlanEndingSoon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Notification;

/** Tells a workspace's billing contacts that a container's paid plan is about to end, or has. */
class PlanNotices
{
    /** @param  'comp'|'cancelled'  $source */
    public function endingSoon(Container $container, CarbonInterface $endsAt, string $source): bool
    {
        if ($container->plan_ending_notified_for?->equalTo($endsAt)) {
            return false;
        }
        $container->loadMissing('workspace', 'plan', 'compedPlan');
        $plan = $source === 'comp' ? ($container->compedPlan ?? $container->plan) : $container->plan;

        Notification::send($container->workspace->billingContacts(), new PlanEndingSoon($container, $plan, $endsAt, $source));
        $container->forceFill(['plan_ending_notified_for' => $endsAt])->saveQuietly();

        return true;
    }

    /** @param  'comp_expired'|'unpaid'|'subscription_ended'  $reason */
    public function movedToFree(Container $container, string $reason): void
    {
        if ($container->trashed()) {
            return;
        }
        $container->loadMissing('workspace');
        Notification::send($container->workspace->billingContacts(), new MovedToFree($container, $reason));
        $container->forceFill(['plan_ending_notified_for' => null])->saveQuietly();
    }
}
