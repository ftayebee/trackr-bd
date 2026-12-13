<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Container;
use App\Models\Plan;
use App\Services\Billing\PlanNotices;
use App\Services\DomainLimits;
use App\Services\Usage\LimitEvaluator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('billing:expire-comps')]
#[Description('Return containers whose complimentary plan has ended to the Free plan')]
class ExpireComps extends Command
{
    public function handle(): int
    {
        $free = Plan::default();
        $expired = 0;

        Container::query()->whereNotNull('comped_plan_id')->where('comped_until', '<', now())
            ->with(['workspace', 'compedPlan'])->each(function (Container $container) use ($free, &$expired) {
                $plan = $container->compedPlan?->code;
                $container->forceFill(['plan_id' => $free->id, 'comped_plan_id' => null, 'comped_until' => null])->save();
                app(PlanNotices::class)->movedToFree($container, 'comp_expired');
                app(LimitEvaluator::class)->evaluate($container->fresh());
                app(DomainLimits::class)->check($container->fresh());
                AuditLog::record('container.comp_expired', $container, $container->workspace, ['plan' => $plan]);
                $expired++;
            });

        $this->info("Expired {$expired} complimentary plan(s).");

        return self::SUCCESS;
    }
}
