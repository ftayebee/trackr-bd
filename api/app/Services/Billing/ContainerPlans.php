<?php

namespace App\Services\Billing;

use App\Models\Container;
use App\Models\Plan;

/** Puts a container on a plan, whichever gateway pays for it, and tells listeners when the plan changed. */
class ContainerPlans
{
    public function assign(Container $container, Plan $plan, array $extra = []): void
    {
        $changed = $container->plan_id !== $plan->id;
        $container->forceFill(['plan_id' => $plan->id] + $extra)->save();
        if ($changed) {
            foreach (SubscriptionMapper::$planChanged as $hook) {
                $hook($container);
            }
        }
    }
}
