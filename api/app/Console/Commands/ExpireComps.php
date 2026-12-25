<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Workspace;
use App\Services\Billing\PlanNotices;
use App\Services\Billing\WorkspacePlans;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('billing:expire-comps')]
#[Description('Return accounts whose complimentary plan has ended to the Free plan')]
class ExpireComps extends Command
{
    public function handle(WorkspacePlans $plans): int
    {
        $free = Plan::default();
        $expired = 0;

        Workspace::query()->whereNotNull('comped_plan_id')->where('comped_until', '<', now())
            ->with('compedPlan')->each(function (Workspace $workspace) use ($free, $plans, &$expired) {
                $plan = $workspace->compedPlan?->code;
                // Changing the plan re-checks usage and domain limits (WorkspacePlans hooks).
                $plans->assign($workspace, $free, ['comped_plan_id' => null, 'comped_until' => null]);
                app(PlanNotices::class)->movedToFree($workspace, 'comp_expired');
                AuditLog::record('workspace.comp_expired', $workspace, $workspace, ['plan' => $plan]);
                $expired++;
            });

        $this->info("Expired {$expired} complimentary plan(s).");

        return self::SUCCESS;
    }
}
