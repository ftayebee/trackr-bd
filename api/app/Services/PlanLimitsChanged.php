<?php

namespace App\Services;

use App\Models\Container;
use App\Models\Plan;
use App\Models\Workspace;
use App\Services\Gateway\GatewayRoutes;

/**
 * What follows a change to a plan's request or domain limit, for every account on it: the gateway gets the
 * new limits, and the hooks run (usage re-checked at once; domains over the limit start the 14-day notice).
 * Used by Admin → Plans and by data migrations that change limits.
 */
class PlanLimitsChanged
{
    /** @var array<string, callable(Workspace): void> Registered in BillingServiceProvider. */
    public static array $hooks = [];

    public function apply(Plan $plan): void
    {
        Container::where('plan_id', $plan->id)->each(fn (Container $c) => app(GatewayRoutes::class)->publishContainer($c));
        Workspace::where('plan_id', $plan->id)->each(function (Workspace $w) {
            foreach (self::$hooks as $hook) {
                $hook($w);
            }
        });
    }
}
