<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\Workspace;

/**
 * Puts an account on a plan, whichever gateway pays for it. Every container in the workspace follows the account's
 * plan; listeners re-check limits once the plan changed.
 */
class WorkspacePlans
{
    public function assign(Workspace $workspace, Plan $plan, array $extra = []): void
    {
        $changed = $workspace->plan_id !== $plan->id;
        $workspace->forceFill(['plan_id' => $plan->id] + $extra)->save();
        if ($changed) {
            // Saving each container republishes its gateway route (ContainerObserver).
            foreach ($workspace->containers()->get() as $container) {
                $container->forceFill(['plan_id' => $plan->id])->save();
            }
            foreach (SubscriptionMapper::$planChanged as $hook) {
                $hook($workspace->fresh());
            }
        }
    }
}
